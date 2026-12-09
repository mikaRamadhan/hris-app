<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RemoteAttendanceRequest extends Model
{
    public const TYPES = ['wfh' => 'WFH', 'kunjungan_klien' => 'Kunjungan Klien', 'lainnya' => 'Lainnya (luar kantor)'];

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
        ];
        if ($this->relationLoaded('employee') && $this->employee) {
            $out['employee'] = ['id' => $this->employee->id, 'full_name' => $this->employee->full_name, 'employee_number' => $this->employee->employee_number];
        }
        if ($withDocs) {
            $out['documents'] = $this->documents->map(fn ($d) => ['id' => $d->id, 'original_name' => $d->original_name, 'size' => $d->size, 'mime' => $d->mime])->values();
        }

        return $out;
    }
}
