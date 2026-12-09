<?php

return [
    // Ambang jarak Euclidean embedding wajah (face-api.js 128-d). Makin kecil makin ketat. Tentukan lewat pengujian.
    'face_threshold' => (float) env('FACE_THRESHOLD', 0.5),
    // Akurasi GPS maksimum (meter) yang diterima saat absensi.
    'max_gps_accuracy' => (int) env('MAX_GPS_ACCURACY', 100),
    'token_hours' => (int) env('API_TOKEN_HOURS', 12),
    'document_max_kb' => 2048,
    // Zona waktu perusahaan: dipakai untuk membaca tanggal/jam yang diinput pada pengajuan absensi luar kantor.
    'timezone' => env('HRIS_TIMEZONE', 'Asia/Jakarta'),
    // Absensi luar kantor: pengajuan boleh mundur maksimal N hari ke belakang, dan jumlah maksimal dokumen pendukung per pengajuan.
    'remote_backdate_days' => (int) env('REMOTE_BACKDATE_DAYS', 3),
    'remote_max_documents' => 5,
];
