<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RemoteAttendanceRequest extends Model
{
    public const TYPES = ['tugas_luar' => 'Tugas Luar Kantor', 'wfh' => 'WFH', 'kunjungan_klien' => 'Kunjungan Klien', 'lainnya' => 'Lainnya (luar kantor)'];

    protected $guarded = ['id'];
    protected $casts = ['attendance_date' => 'date:Y-m-d', 'reviewed_at' => 'datetime'];
    protected $appends = ['type_label'];

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->attendance_type] ?? $this->attendance_type;
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function documents()
    {
        return $this->hasMany(RemoteAttendanceDocument::class);
    }

    public function assignmentLetter()
    {
        return $this->belongsTo(WorkAssignmentLetter::class, 'assignment_letter_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Bentuk data yang dikirim ke frontend (jam dipotong ke HH:MM). */
    public function shape(bool $withDocs = true): array
    {
        $out = [
            'id' => $this->id, 'attendance_type' => $this->attendance_type, 'type_label' => $this->type_label,
            'attendance_date' => $this->attendance_date->toDateString(),
            'start_time' => substr($this->start_time, 0, 5), 'end_time' => substr($this->end_time, 0, 5),
            'destination' => $this->destination, 'description' => $this->description,
            'latitude' => $this->latitude, 'longitude' => $this->longitude, 'accuracy_meters' => $this->accuracy_meters,
            'status' => $this->status, 'review_notes' => $this->review_notes,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(), 'reviewer' => $this->reviewer?->name,
            'created_at' => $this->created_at->toIso8601String(),
            'letter_source' => $this->letter_source,
        ];
        $this->loadMissing('assignmentLetter.issuer');
        $l = $this->assignmentLetter;
        $out['letter'] = $l ? [
            'id' => $l->id, 'letter_number' => $l->letter_number, 'destination' => $l->destination, 'purpose' => $l->purpose,
            'start_date' => $l->start_date->toDateString(), 'end_date' => $l->end_date->toDateString(),
            'status' => $l->status, 'effective_status' => $l->effectiveStatus(), 'has_file' => (bool) $l->file_path, 'file_name' => $l->file_name,
            'issuer' => $l->issuer?->name, 'issued_at' => $l->created_at?->toIso8601String(),
        ] : null;
        if ($this->relationLoaded('employee') && $this->employee) {
            $out['employee'] = ['id' => $this->employee->id, 'full_name' => $this->employee->full_name, 'employee_number' => $this->employee->employee_number];
        }
        if ($withDocs) {
            $isPhoto = fn ($d) => $d->kind === RemoteAttendanceDocument::KIND_PHOTO;
            $out['documents'] = $this->documents->reject($isPhoto)->map(fn ($d) => ['id' => $d->id, 'original_name' => $d->original_name, 'size' => $d->size, 'mime' => $d->mime])->values();
            // Foto bukti langsung: waktu ambil (perangkat), waktu unggah (server), dan koordinat.
            $out['photos'] = $this->documents->filter($isPhoto)->map(fn ($d) => [
                'id' => $d->id, 'original_name' => $d->original_name, 'size' => $d->size, 'mime' => $d->mime,
                'captured_at' => $d->captured_at?->toIso8601String(), 'uploaded_at' => $d->created_at?->toIso8601String(),
                'latitude' => $d->latitude, 'longitude' => $d->longitude, 'accuracy_meters' => $d->accuracy_meters,
            ])->values();
        }

        return $out;
    }
}
