<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeNotification extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['read_at' => 'datetime'];

    public function letter()
    {
        return $this->belongsTo(WorkAssignmentLetter::class, 'work_assignment_letter_id');
    }

    /** Buat notifikasi surat tugas untuk karyawan penerima. */
    public static function forLetter(WorkAssignmentLetter $l, string $type, ?int $employeeId = null): self
    {
        $period = $l->start_date->format('d/m/Y') . ' s/d ' . $l->end_date->format('d/m/Y');
        [$title, $msg] = match ($type) {
            'letter_updated' => ['Surat Tugas Luar Kantor diperbarui', "HRD memperbarui surat tugas {$l->letter_number}: {$l->destination} ($period)."],
            'letter_cancelled' => ['Surat Tugas Luar Kantor dibatalkan', "Surat tugas {$l->letter_number} ke {$l->destination} dibatalkan oleh HRD." . ($l->cancel_reason ? " Alasan: {$l->cancel_reason}" : '')],
            default => ['Surat Tugas Luar Kantor baru', "HRD menerbitkan surat tugas {$l->letter_number} ke {$l->destination} ($period). Unduh surat, lalu ajukan absensi luar kantor selama masa tugas."],
        };

        return static::create(['employee_id' => $employeeId ?? $l->employee_id, 'type' => $type, 'title' => $title, 'message' => $msg, 'work_assignment_letter_id' => $l->id]);
    }

    public function shape(): array
    {
        return [
            'id' => $this->id, 'type' => $this->type, 'title' => $this->title, 'message' => $this->message,
            'read' => $this->read_at !== null, 'read_at' => $this->read_at?->toIso8601String(), 'created_at' => $this->created_at?->toIso8601String(),
            'letter' => $this->letter?->shape(),
        ];
    }
}
