<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Notifikasi karyawan (saat ini: surat tugas luar kantor yang diterbitkan / diubah / dibatalkan HRD). */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('employee_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20); // letter_issued | letter_updated | letter_cancelled
            $t->string('title', 150);
            $t->text('message');
            $t->foreignId('work_assignment_letter_id')->nullable()->constrained('work_assignment_letters')->cascadeOnDelete();
            $t->dateTime('read_at')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'read_at']);
        });

        // Surat yang sudah terbit sebelum fitur ini ada tetap muncul di halaman notifikasi karyawan.
        $now = now();
        $rows = DB::table('work_assignment_letters')->get()->map(fn ($l) => [
            'employee_id' => $l->employee_id, 'type' => $l->status === 'cancelled' ? 'letter_cancelled' : 'letter_issued',
            'title' => $l->status === 'cancelled' ? 'Surat Tugas Luar Kantor dibatalkan' : 'Surat Tugas Luar Kantor baru',
            'message' => 'Surat tugas ' . $l->letter_number . ' ke ' . $l->destination . ' (' . $l->start_date . ' s/d ' . $l->end_date . ').',
            'work_assignment_letter_id' => $l->id, 'read_at' => null, 'created_at' => $l->created_at ?? $now, 'updated_at' => $now,
        ])->all();
        if ($rows) {
            DB::table('employee_notifications')->insert($rows);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_notifications');
    }
};
