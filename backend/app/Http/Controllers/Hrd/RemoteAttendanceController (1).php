<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Http\Controllers\RemoteAttendanceController as EmployeeSide;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\RemoteAttendanceRequest;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Persetujuan absensi luar kantor oleh HRD. */
class RemoteAttendanceController extends Controller
{
    public function index(Request $r)
    {
        return RemoteAttendanceRequest::with(['employee:id,full_name,employee_number', 'documents', 'reviewer:id,name'])
            ->when($r->status, fn ($q, $v) => $q->where('status', $v))
            ->when($r->attendance_type, fn ($q, $v) => $q->where('attendance_type', $v))
            ->when($r->from, fn ($q, $v) => $q->whereDate('attendance_date', '>=', $v))
            ->when($r->to, fn ($q, $v) => $q->whereDate('attendance_date', '<=', $v))
            ->when($r->q, fn ($q, $v) => $q->whereHas('employee', fn ($w) => $w->where('full_name', 'like', "%$v%")->orWhere('employee_number', 'like', "%$v%")))
            // Yang menunggu persetujuan ditampilkan lebih dulu.
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('attendance_date')->orderByDesc('id')
            ->paginate(15)->through(fn (RemoteAttendanceRequest $x) => $x->shape());
    }

    public function show(int $id)
    {
        return RemoteAttendanceRequest::with(['employee:id,full_name,employee_number', 'documents', 'reviewer:id,name'])->findOrFail($id)->shape();
    }

    public function document(int $id, int $docId)
    {
        $doc = RemoteAttendanceRequest::findOrFail($id)->documents()->findOrFail($docId);

        return EmployeeSide::download($doc);
    }

    /** Menyetujui: membuat catatan kehadiran (attendance_records) bersumber "remote" sehingga muncul di rekap absensi. */
    public function approve(Request $r, int $id)
    {
        $data = $r->validate(['notes' => 'nullable|string|max:1000']);

        $req = DB::transaction(function () use ($r, $id, $data) {
            $req = RemoteAttendanceRequest::with('employee')->lockForUpdate()->findOrFail($id);
            if ($req->status !== 'pending') {
                abort(422, 'Pengajuan ini sudah diproses atau dibatalkan.');
            }
            $date = $req->attendance_date->toDateString();
            if (AttendanceRecord::where('employee_id', $req->employee_id)->whereDate('attendance_date', $date)->exists()) {
                abort(422, 'Karyawan sudah memiliki catatan absensi pada tanggal tersebut. Tolak pengajuan ini atau periksa rekap absensi.');
            }

            $record = AttendanceRecord::create([
                'employee_id' => $req->employee_id, 'attendance_date' => $date,
                'check_in_at' => $this->toAppTime($date, $req->start_time), 'check_out_at' => $this->toAppTime($date, $req->end_time),
                'attendance_status' => 'remote', 'attendance_source' => 'remote', 'remote_attendance_request_id' => $req->id,
                'notes' => $req->type_label . ($req->destination ? ': ' . $req->destination : ''),
            ]);
            $req->update(['status' => 'approved', 'reviewed_by' => $r->user()->id, 'reviewed_at' => now(), 'review_notes' => $data['notes'] ?? null]);
            AuditLog::record($r->user(), 'remote_attendance.approve', $req, ['record_id' => $record->id]);

            return $req;
        });

        return $req->load(['employee:id,full_name,employee_number', 'documents', 'reviewer:id,name'])->shape();
    }

    /** Jam yang diinput karyawan adalah jam setempat perusahaan; disimpan sebagai waktu absolut seperti absensi lainnya. */
    private function toAppTime(string $date, string $time): Carbon
    {
        return Carbon::parse("$date $time", config('hris.timezone'))->setTimezone(config('app.timezone'));
    }

    public function reject(Request $r, int $id)
    {
        $data = $r->validate(['notes' => 'required|string|max:1000'], ['notes.required' => 'Alasan penolakan wajib diisi.']);

        $req = DB::transaction(function () use ($r, $id, $data) {
            $req = RemoteAttendanceRequest::lockForUpdate()->findOrFail($id);
            if ($req->status !== 'pending') {
                abort(422, 'Pengajuan ini sudah diproses atau dibatalkan.');
            }
            $req->update(['status' => 'rejected', 'reviewed_by' => $r->user()->id, 'reviewed_at' => now(), 'review_notes' => $data['notes']]);
            AuditLog::record($r->user(), 'remote_attendance.reject', $req);

            return $req;
        });

        return $req->load(['employee:id,full_name,employee_number', 'documents', 'reviewer:id,name'])->shape();
    }
}
