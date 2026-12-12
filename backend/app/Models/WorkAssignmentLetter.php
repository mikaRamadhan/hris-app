<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkAssignmentLetter extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['file_path'];
    protected $casts = ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'cancelled_at' => 'datetime'];

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function requests()
    {
        return $this->hasMany(RemoteAttendanceRequest::class, 'assignment_letter_id');
    }

    /** Nomor surat otomatis, mis. 007/ST-HRD/XII/2026. */
    public static function nextNumber(): string
    {
        $now = now(config('hris.timezone'));
        $roman = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
        $suffix = '/ST-HRD/' . $roman[$now->month] . '/' . $now->year;
        $seq = static::where('letter_number', 'like', '%/ST-HRD/%/' . $now->year)->count() + 1;
        do {
            $no = sprintf('%03d', $seq++) . $suffix;
        } while (static::where('letter_number', $no)->exists());

        return $no;
    }

    /** cancelled | upcoming (belum mulai) | active (sedang berlaku) | expired (sudah lewat). */
    public function effectiveStatus(): string
    {
        if ($this->status === 'cancelled') {
            return 'cancelled';
        }
        $today = now(config('hris.timezone'))->toDateString();

        return $this->start_date->toDateString() > $today ? 'upcoming' : ($this->end_date->toDateString() < $today ? 'expired' : 'active');
    }

    public function shape(): array
    {
        $out = [
            'id' => $this->id, 'letter_number' => $this->letter_number,
            'destination' => $this->destination, 'purpose' => $this->purpose,
            'start_date' => $this->start_date->toDateString(), 'end_date' => $this->end_date->toDateString(),
            'status' => $this->status, 'effective_status' => $this->effectiveStatus(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(), 'cancel_reason' => $this->cancel_reason,
            'has_file' => (bool) $this->file_path, 'file_name' => $this->file_name, 'file_size' => $this->file_size, 'file_mime' => $this->file_mime,
            'issued_at' => $this->created_at?->toIso8601String(), 'issuer' => $this->issuer?->name,
        ];
        if ($this->relationLoaded('employee') && $this->employee) {
            $out['employee'] = ['id' => $this->employee->id, 'full_name' => $this->employee->full_name, 'employee_number' => $this->employee->employee_number];
        }
        if (isset($this->requests_count)) {
            $out['requests_count'] = (int) $this->requests_count;
        }

        return $out;
    }
}
