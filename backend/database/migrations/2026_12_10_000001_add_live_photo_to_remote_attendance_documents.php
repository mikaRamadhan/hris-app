<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto bukti langsung (live) pada absensi luar kantor.
 * Foto disimpan di tabel dokumen yang sudah ada dan dibedakan lewat kolom `kind`.
 * Waktu unggah di server = created_at; waktu ambil foto dari perangkat = captured_at.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('remote_attendance_documents', function (Blueprint $t) {
            $t->string('kind', 12)->default('document')->after('remote_attendance_request_id'); // document | live_photo
            $t->dateTime('captured_at')->nullable()->after('size');
            $t->decimal('latitude', 10, 7)->nullable()->after('captured_at');
            $t->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $t->unsignedInteger('accuracy_meters')->nullable()->after('longitude');
            $t->index(['remote_attendance_request_id', 'kind'], 'rad_request_kind_idx');
        });
    }

    public function down(): void
    {
        Schema::table('remote_attendance_documents', function (Blueprint $t) {
            $t->dropIndex('rad_request_kind_idx');
            $t->dropColumn(['kind', 'captured_at', 'latitude', 'longitude', 'accuracy_meters']);
        });
    }
};
