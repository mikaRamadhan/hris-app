<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Surat Keterangan Tugas Luar Kantor yang diterbitkan HRD/Admin untuk karyawan,
 * dan tautannya ke pengajuan absensi luar kantor.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('work_assignment_letters', function (Blueprint $t) {
            $t->id();
            $t->string('letter_number', 60)->unique();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->string('destination', 200);          // tujuan / lokasi tugas
            $t->text('purpose');                     // keperluan
            $t->date('start_date');
            $t->date('end_date');
            $t->string('file_path')->nullable();     // lampiran surat (PDF/gambar); kosong bila memakai surat hasil generate sistem
            $t->string('file_name')->nullable();
            $t->string('file_mime', 100)->nullable();
            $t->unsignedInteger('file_size')->nullable();
            $t->string('status', 10)->default('active'); // active | cancelled
            $t->dateTime('cancelled_at')->nullable();
            $t->text('cancel_reason')->nullable();
            $t->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['employee_id', 'start_date', 'end_date']);
        });

        Schema::table('remote_attendance_requests', function (Blueprint $t) {
            $t->foreignId('assignment_letter_id')->nullable()->after('employee_id')->constrained('work_assignment_letters')->nullOnDelete();
            $t->string('letter_source', 10)->default('upload')->after('assignment_letter_id'); // issued (surat dari HRD) | upload (surat mendadak diunggah karyawan)
        });
    }

    public function down(): void
    {
        Schema::table('remote_attendance_requests', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assignment_letter_id');
            $t->dropColumn('letter_source');
        });
        Schema::dropIfExists('work_assignment_letters');
    }
};
