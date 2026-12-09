<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi luar kantor (WFH, kunjungan klien, dll.): pengajuan karyawan + dokumen pendukung, disetujui/ditolak HRD.
 * Tabel absensi lama (attendance_records) tidak diubah strukturnya selain dua kolom penanda sumber.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('remote_attendance_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->string('attendance_type', 20); // wfh | kunjungan_klien | lainnya
            $t->date('attendance_date');
            $t->time('start_time');
            $t->time('end_time');
            $t->string('destination')->nullable(); // nama klien / lokasi kunjungan
            $t->text('description');
            $t->decimal('latitude', 10, 7)->nullable(); // lokasi saat mengajukan (opsional, hanya sebagai informasi pendukung)
            $t->decimal('longitude', 10, 7)->nullable();
            $t->unsignedInteger('accuracy_meters')->nullable();
            $t->string('status', 10)->default('pending'); // pending | approved | rejected | cancelled
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('reviewed_at')->nullable();
            $t->text('review_notes')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'attendance_date']);
            $t->index('status');
        });

        Schema::create('remote_attendance_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('remote_attendance_request_id')->constrained('remote_attendance_requests')->cascadeOnDelete();
            $t->string('original_name');
            $t->string('path');
            $t->string('mime', 100);
            $t->unsignedInteger('size');
            $t->timestamps();
        });

        Schema::table('attendance_records', function (Blueprint $t) {
            $t->string('attendance_source', 10)->default('face')->after('attendance_status'); // face | remote
            $t->foreignId('remote_attendance_request_id')->nullable()->after('attendance_source')
                ->constrained('remote_attendance_requests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $t) {
            $t->dropConstrainedForeignId('remote_attendance_request_id');
            $t->dropColumn('attendance_source');
        });
        Schema::dropIfExists('remote_attendance_documents');
        Schema::dropIfExists('remote_attendance_requests');
    }
};
