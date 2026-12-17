<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['details' => 'array'];

    private const ACTION_META = [
        'application.apply' => ['Melamar lowongan kerja', 'info'],
        'selection.result' => ['Mencatat hasil seleksi', 'prim'],
        'selection.announce' => ['Mengumumkan hasil seleksi', 'info'],
        'employee.convert' => ['Mengangkat pelamar menjadi karyawan', 'ok'],
        'vacancy.create' => ['Membuka lowongan kerja', 'info'],
        'vacancy.update' => ['Memperbarui lowongan kerja', 'prim'],
        'vacancy.close_or_archive' => ['Menutup lowongan kerja', 'warn'],
        'remote_attendance.submit' => ['Mengajukan absensi luar kantor', 'info'],
        'remote_attendance.approve' => ['Menyetujui absensi luar kantor', 'ok'],
        'remote_attendance.reject' => ['Menolak absensi luar kantor', 'bad'],
        'remote_attendance.cancel' => ['Membatalkan absensi luar kantor', 'warn'],
        'remote_attendance.delete' => ['Menghapus pengajuan luar kantor', 'warn'],
        'leave.submit' => ['Mengajukan cuti / izin', 'info'],
        'leave.approve' => ['Menyetujui pengajuan cuti', 'ok'],
        'leave.reject' => ['Menolak pengajuan cuti', 'bad'],
        'leave.cancel' => ['Membatalkan pengajuan cuti', 'warn'],
        'leave.quota' => ['Mengatur kuota cuti', 'prim'],
        'assignment_letter.create' => ['Menerbitkan surat tugas', 'info'],
        'assignment_letter.update' => ['Memperbarui surat tugas', 'prim'],
        'assignment_letter.cancel' => ['Membatalkan surat tugas', 'warn'],
        'assignment_letter.delete' => ['Menghapus surat tugas', 'bad'],
        'face.register' => ['Mendaftarkan wajah', 'ok'],
        'face.update' => ['Memperbarui data wajah', 'prim'],
        'face.delete' => ['Menghapus data wajah', 'warn'],
        'face.photo.view' => ['Melihat foto wajah', ''],
        'attendance.submit' => ['Melakukan absensi', 'ok'],
        'attendance.photo.view' => ['Melihat foto absensi', ''],
        'attendance.delete' => ['Menghapus data absensi', 'bad'],
        'attendance.export' => ['Mengekspor rekap absensi', 'info'],
        'employee.create' => ['Menambah data karyawan', 'info'],
        'employee.update' => ['Memperbarui data karyawan', 'prim'],
        'employee.deactivate' => ['Menonaktifkan karyawan', 'warn'],
        'employee.export' => ['Mengekspor data karyawan', 'info'],
        'location.create' => ['Menambah lokasi absensi', 'info'],
        'location.update' => ['Memperbarui lokasi absensi', 'prim'],
        'location.delete' => ['Menghapus lokasi absensi', 'warn'],
        'user.create' => ['Membuat akun pengguna', 'info'],
        'user.update' => ['Memperbarui akun pengguna', 'prim'],
        'company.update' => ['Memperbarui profil perusahaan', 'prim'],
        'profile.photo_update' => ['Memperbarui foto profil', 'prim'],
        'profile.photo_delete' => ['Menghapus foto profil', 'warn'],
    ];

    private const STAGE_LABELS = ['screening' => 'Seleksi berkas', 'interview' => 'Wawancara', 'final' => 'Keputusan akhir'];
    private const RESULT_LABELS = ['pass' => 'Lulus', 'fail' => 'Tidak lulus', 'pending' => 'Menunggu', 'accepted' => 'Diterima', 'rejected' => 'Ditolak'];
    private const ROLE_LABELS = ['admin' => 'Admin', 'hrd' => 'HRD', 'karyawan' => 'Karyawan', 'pelamar' => 'Pelamar'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function record(?User $user, string $action, ?Model $subject = null, array $details = []): void
    {
        static::create([
            'user_id' => $user?->id,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'details' => $details ?: null,
            'ip' => request()?->ip(),
        ]);
    }

    /** Ubah daftar log mentah menjadi deskripsi aktivitas yang mudah dibaca oleh Admin. */
    public static function formatPage(LengthAwarePaginator $paginator): LengthAwarePaginator
    {
        $refs = static::loadSubjects($paginator->getCollection());

        return $paginator->through(function (self $log) use ($refs) {
            [$label, $tone] = self::ACTION_META[$log->action] ?? [ucfirst(str_replace(['.', '_'], ' ', $log->action)), 'prim'];
            $d = $log->details ?? [];

            if ($log->action === 'selection.result') {
                $tone = match ($d['result'] ?? null) {
                    'pass' => 'ok',
                    'fail' => 'bad',
                    default => 'prim',
                };
            } elseif ($log->action === 'selection.announce') {
                $tone = ($d['status'] ?? null) === 'accepted' ? 'ok' : (($d['status'] ?? null) === 'rejected' ? 'bad' : 'info');
            }

            return [
                'id' => $log->id,
                'created_at' => $log->created_at?->toIso8601String(),
                'ip' => $log->ip,
                'user' => $log->user ? [
                    'id' => $log->user->id,
                    'name' => $log->user->name,
                    'role' => $log->user->role,
                    'role_label' => self::ROLE_LABELS[$log->user->role] ?? $log->user->role,
                ] : null,
                'action' => $log->action,
                'action_label' => $label,
                'tone' => $tone,
                'summary' => self::buildSummary($log, $refs),
            ];
        });
    }

    private static function loadSubjects($logs): array
    {
        $ids = [];
        foreach ($logs as $l) {
            if ($l->subject_type && $l->subject_id) {
                $ids[$l->subject_type][] = $l->subject_id;
            }
        }
        $refs = [];
        if (!empty($ids['Employee'])) {
            $refs['Employee'] = Employee::withTrashed()->whereIn('id', array_unique($ids['Employee']))->get(['id', 'full_name', 'employee_number'])->keyBy('id');
        }
        if (!empty($ids['Vacancy'])) {
            $refs['Vacancy'] = Vacancy::withTrashed()->whereIn('id', array_unique($ids['Vacancy']))->get(['id', 'title'])->keyBy('id');
        }
        if (!empty($ids['Application'])) {
            $refs['Application'] = Application::with([
                'applicant:id,full_name',
                'vacancy' => fn ($q) => $q->withTrashed()->select('id', 'title'),
            ])->whereIn('id', array_unique($ids['Application']))->get(['id', 'applicant_id', 'vacancy_id'])->keyBy('id');
        }
        if (!empty($ids['RemoteAttendanceRequest'])) {
            $refs['RemoteAttendanceRequest'] = RemoteAttendanceRequest::with('employee:id,full_name')
                ->whereIn('id', array_unique($ids['RemoteAttendanceRequest']))->get(['id', 'employee_id', 'attendance_type', 'attendance_date'])->keyBy('id');
        }
        if (!empty($ids['AttendanceLocation'])) {
            $refs['AttendanceLocation'] = AttendanceLocation::whereIn('id', array_unique($ids['AttendanceLocation']))->get(['id', 'location_name'])->keyBy('id');
        }
        if (!empty($ids['AttendanceRecord'])) {
            $refs['AttendanceRecord'] = AttendanceRecord::with('employee:id,full_name')
                ->whereIn('id', array_unique($ids['AttendanceRecord']))->get(['id', 'employee_id', 'attendance_date'])->keyBy('id');
        }
        if (!empty($ids['LeaveRequest']) && LeaveRequest::tableReady()) {
            $refs['LeaveRequest'] = LeaveRequest::with('employee:id,full_name')
                ->whereIn('id', array_unique($ids['LeaveRequest']))->get(['id', 'employee_id', 'type', 'start_date', 'end_date'])->keyBy('id');
        }
        if (!empty($ids['WorkAssignmentLetter'])) {
            $refs['WorkAssignmentLetter'] = WorkAssignmentLetter::with('employee:id,full_name')
                ->whereIn('id', array_unique($ids['WorkAssignmentLetter']))->get(['id', 'employee_id', 'letter_number', 'destination'])->keyBy('id');
        }
        if (!empty($ids['User'])) {
            $refs['User'] = User::whereIn('id', array_unique($ids['User']))->get(['id', 'name', 'role'])->keyBy('id');
        }

        return $refs;
    }

    private static function buildSummary(self $log, array $refs): string
    {
        $d = $log->details ?? [];
        $sub = ($log->subject_type && $log->subject_id) ? ($refs[$log->subject_type][$log->subject_id] ?? null) : null;
        $fmtDate = fn ($v) => $v ? Carbon::parse($v)->locale('id')->translatedFormat('d M Y') : '';

        return match ($log->action) {
            'application.apply' => 'Lowongan: ' . ($sub?->vacancy?->title ?? $d['vacancy'] ?? '-'),
            'selection.result' => trim(implode(' · ', array_filter([
                $sub?->applicant?->full_name ? 'Pelamar ' . $sub->applicant->full_name : null,
                $sub?->vacancy?->title,
                trim((self::STAGE_LABELS[$d['stage'] ?? ''] ?? '') . ' — ' . (self::RESULT_LABELS[$d['result'] ?? ''] ?? ''), ' —'),
            ]))),
            'selection.announce' => trim(implode(' · ', array_filter([
                $sub?->applicant?->full_name ? 'Pelamar ' . $sub->applicant->full_name : null,
                $sub?->vacancy?->title,
                self::RESULT_LABELS[$d['status'] ?? ''] ?? null,
            ]))),
            'employee.convert', 'employee.create', 'employee.update', 'employee.deactivate',
            'face.register', 'face.update', 'face.delete', 'face.photo.view' => $sub
                ? 'Karyawan: ' . $sub->full_name . ($sub->employee_number ? " ({$sub->employee_number})" : '')
                : 'Data karyawan',
            'vacancy.create', 'vacancy.update', 'vacancy.close_or_archive' => $sub ? 'Lowongan: ' . $sub->title : 'Data lowongan',
            'remote_attendance.submit', 'remote_attendance.approve', 'remote_attendance.reject', 'remote_attendance.cancel', 'remote_attendance.delete' => trim(implode(' · ', array_filter([
                $sub ? $sub->type_label : (RemoteAttendanceRequest::TYPES[$d['type'] ?? ''] ?? 'Luar kantor'),
                $log->action !== 'remote_attendance.submit' ? $sub?->employee?->full_name : null,
                $sub ? $fmtDate($sub->attendance_date) : (!empty($d['date']) ? $fmtDate($d['date']) : null),
            ]))),
            'leave.submit', 'leave.approve', 'leave.reject', 'leave.cancel' => trim(implode(' · ', array_filter([
                $sub ? $sub->type_label : (LeaveRequest::TYPES[$d['type'] ?? '']['label'] ?? 'Pengajuan cuti'),
                in_array($log->action, ['leave.approve', 'leave.reject'], true) ? $sub?->employee?->full_name : null,
                $sub ? ($fmtDate($sub->start_date) . ($sub->end_date->ne($sub->start_date) ? ' – ' . $fmtDate($sub->end_date) : '')) : (!empty($d['days']) ? $d['days'] . ' hari' : null),
            ]))),
            'leave.quota' => ($sub ? 'Karyawan: ' . $sub->full_name : 'Kuota cuti') . (!empty($d['year']) ? ' · Tahun ' . $d['year'] : ''),
            'assignment_letter.create', 'assignment_letter.update', 'assignment_letter.cancel', 'assignment_letter.delete' => trim(implode(' · ', array_filter([
                ($sub?->letter_number ?? $d['number'] ?? null) ? 'No. ' . ($sub?->letter_number ?? $d['number']) : null,
                $sub?->employee?->full_name,
                $sub?->destination,
            ]))),
            'location.create', 'location.update', 'location.delete' => $sub ? 'Lokasi: ' . $sub->location_name : 'Lokasi absensi',
            'attendance.submit', 'attendance.photo.view', 'attendance.delete' => trim(implode(' · ', array_filter([
                $sub?->employee?->full_name ? 'Karyawan: ' . $sub->employee->full_name : null,
                $sub ? $fmtDate($sub->attendance_date) : (!empty($d['date']) ? $fmtDate($d['date']) : null),
                ($d['which'] ?? null) === 'in' ? 'Foto masuk' : (($d['which'] ?? null) === 'out' ? 'Foto pulang' : null),
            ]))),
            'attendance.export', 'employee.export' => isset($d['count']) ? $d['count'] . ' data diekspor' : 'Ekspor data',
            'user.create', 'user.update' => trim(implode(' · ', array_filter([
                $sub?->name ? 'Akun: ' . $sub->name : 'Akun pengguna',
                self::ROLE_LABELS[$d['role'] ?? $sub?->role ?? ''] ?? null,
            ]))),
            'company.update' => 'Profil perusahaan diperbarui',
            'profile.photo_update' => 'Foto profil akun diperbarui',
            'profile.photo_delete' => 'Foto profil akun dihapus',
            default => '-',
        } ?: '-';
    }
}
