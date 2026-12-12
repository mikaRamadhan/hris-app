<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\AttendanceAttempt;
use App\Models\AttendanceLocation;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\RemoteAttendanceRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AttendanceController extends Controller
{
    // --- Lokasi absensi ---
    private function locRules(): array
    {
        return [
            'location_name' => 'required|string|max:120',
            'address' => 'nullable|string|max:500',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'radius_meters' => 'required|integer|min:10|max:5000',
            'is_active' => 'boolean',
        ];
    }

    public function locations()
    {
        return AttendanceLocation::orderBy('location_name')->get();
    }

    public function storeLocation(Request $r)
    {
        $l = AttendanceLocation::create($r->validate($this->locRules()) + ['created_by' => $r->user()->id]);
        AuditLog::record($r->user(), 'location.create', $l);

        return response()->json($l, 201);
    }

    public function updateLocation(Request $r, int $id)
    {
        $l = AttendanceLocation::findOrFail($id);
        $l->update($r->validate($this->locRules()));
        AuditLog::record($r->user(), 'location.update', $l);

        return $l;
    }

    public function destroyLocation(Request $r, int $id)
    {
        $l = AttendanceLocation::findOrFail($id);
        if (AttendanceRecord::where('attendance_location_id', $id)->exists()) {
            $l->update(['is_active' => false]);
            $msg = 'Lokasi sudah memiliki riwayat absensi sehingga hanya dinonaktifkan.';
        } else {
            $l->delete();
            $msg = 'Lokasi dihapus.';
        }
        AuditLog::record($r->user(), 'location.delete', $l);

        return ['message' => $msg];
    }

    // --- Rekap ---
    private function recordQuery(Request $r)
    {
        return AttendanceRecord::with(['employee:id,full_name,employee_number', 'location:id,location_name', 'remoteRequest:id,attendance_type,destination'])
            ->when($r->from, fn ($q, $v) => $q->whereDate('attendance_date', '>=', $v))
            ->when($r->to, fn ($q, $v) => $q->whereDate('attendance_date', '<=', $v))
            ->when($r->employee_id, fn ($q, $v) => $q->where('employee_id', $v))
            ->when($r->location_id, fn ($q, $v) => $q->where('attendance_location_id', $v))
            ->when($r->source, fn ($q, $v) => $q->where('attendance_source', $v))
            ->orderByDesc('attendance_date')->orderByDesc('check_in_at');
    }

    public function records(Request $r)
    {
        return $this->recordQuery($r)->paginate(20)->through(function (AttendanceRecord $a) {
            $reason = $this->deleteBlock($a);
            $a->setAttribute('can_delete', $reason === null);
            $a->setAttribute('delete_block_reason', $reason);

            return $a;
        });
    }

    /**
     * Alasan absensi tidak boleh dihapus, atau null bila boleh.
     * Boleh dihapus selama tanggal absensi belum terlewat ("hari ini" = yang paling awal antara tanggal server dan tanggal zona waktu perusahaan,
     * agar tidak meleset di sekitar tengah malam bila zona waktu server berbeda).
     */
    private function deleteBlock(AttendanceRecord $a): ?string
    {
        $days = (int) config('hris.attendance_delete_max_days', 0);
        $today = min(now()->toDateString(), now(config('hris.timezone', 'Asia/Jakarta'))->toDateString());
        $limit = \Carbon\Carbon::parse($today)->subDays($days)->toDateString();
        if ($a->attendance_date->toDateString() < $limit) {
            return $days > 0
                ? "Batas penghapusan terlewat: absensi hanya dapat dihapus maksimal $days hari setelah tanggalnya."
                : 'Batas penghapusan terlewat: absensi hanya dapat dihapus pada hari yang sama dengan tanggal absensinya.';
        }

        return null;
    }

    /**
     * Menghapus catatan absensi (koreksi, mis. salah check-in) agar karyawan dapat absen ulang. Dibatasi sesuai deleteBlock().
     * Bila catatan berasal dari pengajuan luar kantor yang disetujui, pengajuannya dikembalikan ke status Menunggu.
     */
    public function destroy(Request $r, int $id)
    {
        $data = $r->validate(['reason' => 'required|string|min:5|max:300'], ['reason.required' => 'Alasan penghapusan wajib diisi.', 'reason.min' => 'Alasan minimal 5 karakter.']);
        $a = AttendanceRecord::with('employee:id,full_name,employee_number')->findOrFail($id);
        if ($reason = $this->deleteBlock($a)) {
            return response()->json(['message' => $reason], 422);
        }

        $reverted = DB::transaction(function () use ($r, $a, $data) {
            $revertedId = null;
            if ($a->attendance_source === 'remote' && $a->remote_attendance_request_id) {
                $req = RemoteAttendanceRequest::lockForUpdate()->find($a->remote_attendance_request_id);
                if ($req && $req->status === 'approved') {
                    $req->update(['status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null, 'review_notes' => null]);
                    $revertedId = $req->id;
                }
            }
            AuditLog::record($r->user(), 'attendance.delete', $a, [
                'employee' => $a->employee?->full_name, 'employee_number' => $a->employee?->employee_number, 'date' => $a->attendance_date->toDateString(),
                'check_in' => $a->check_in_at?->toDateTimeString(), 'check_out' => $a->check_out_at?->toDateTimeString(), 'status' => $a->attendance_status,
                'source' => $a->attendance_source, 'reverted_remote_request' => $revertedId, 'reason' => $data['reason'],
            ]);
            $a->delete();

            return $revertedId;
        });

        return ['message' => $reverted
            ? 'Absensi dihapus. Pengajuan luar kantor terkait dikembalikan ke status Menunggu persetujuan HRD.'
            : 'Absensi dihapus. Karyawan dapat melakukan absensi ulang untuk hari tersebut.'];
    }

    public function attempts(Request $r)
    {
        return AttendanceAttempt::with('employee:id,full_name,employee_number')
            ->when($r->only_failed, fn ($q) => $q->where('success', false))
            ->latest()->paginate(20);
    }

    public function export(Request $r)
    {
        $rows = $this->recordQuery($r)->get();
        AuditLog::record($r->user(), 'attendance.export', null, ['count' => $rows->count()]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Tanggal', 'No. Karyawan', 'Nama', 'Lokasi', 'Check-in', 'Check-out', 'Jarak In (m)', 'Jarak Out (m)', 'Status']);
            foreach ($rows as $a) {
                fputcsv($out, [$a->attendance_date->toDateString(), $a->employee?->employee_number, $a->employee?->full_name, $a->location?->location_name ?? ($a->remoteRequest ? (RemoteAttendanceRequest::TYPES[$a->remoteRequest->attendance_type] ?? 'Luar kantor') . ($a->remoteRequest->destination ? ' - ' . $a->remoteRequest->destination : '') : null),
                    $a->check_in_at?->format('H:i:s'), $a->check_out_at?->format('H:i:s'), $a->check_in_distance_meters, $a->check_out_distance_meters,
                    match ($a->attendance_status) { 'completed' => 'Selesai', 'remote' => 'Luar kantor (disetujui)', default => 'Sudah check-in' }]);
            }
            fclose($out);
        }, 'rekap-absensi.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
