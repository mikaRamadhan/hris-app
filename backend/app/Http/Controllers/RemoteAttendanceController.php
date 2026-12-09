<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\RemoteAttendanceDocument;
use App\Models\RemoteAttendanceRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Absensi luar kantor (sisi karyawan): mengajukan WFH / kunjungan klien dengan dokumen pendukung. */
class RemoteAttendanceController extends Controller
{
    private function employee(Request $r)
    {
        $e = $r->user()->employee()->first();
        abort_unless($e && $e->is_active, 403, 'Data karyawan tidak ditemukan atau tidak aktif.');

        return $e;
    }

    private function own(Request $r, int $id): RemoteAttendanceRequest
    {
        return RemoteAttendanceRequest::where('employee_id', $this->employee($r)->id)->with(['documents', 'reviewer:id,name'])->findOrFail($id);
    }

    public function index(Request $r)
    {
        $e = $this->employee($r);

        return RemoteAttendanceRequest::with(['documents', 'reviewer:id,name'])->where('employee_id', $e->id)
            ->orderByDesc('attendance_date')->orderByDesc('id')->paginate(10)
            ->through(fn (RemoteAttendanceRequest $x) => $x->shape());
    }

    public function show(Request $r, int $id)
    {
        return $this->own($r, $id)->shape();
    }

    public function store(Request $r)
    {
        $e = $this->employee($r);
        $back = config('hris.remote_backdate_days');
        $today = now(config('hris.timezone'));
        $data = $r->validate([
            'attendance_type' => ['required', Rule::in(array_keys(RemoteAttendanceRequest::TYPES))],
            'attendance_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:' . $today->toDateString(), 'after_or_equal:' . $today->copy()->subDays($back)->toDateString()],
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'destination' => 'nullable|string|max:200|required_if:attendance_type,kunjungan_klien',
            'description' => 'required|string|min:10|max:2000',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
            'documents' => 'required|array|min:1|max:' . config('hris.remote_max_documents'),
            'documents.*' => 'required|file|mimes:pdf,jpg,jpeg,png|max:' . config('hris.document_max_kb'),
        ], [
            'attendance_date.after_or_equal' => "Tanggal absensi maksimal $back hari ke belakang.",
            'attendance_date.before_or_equal' => 'Tanggal absensi tidak boleh di masa depan.',
            'end_time.after' => 'Jam selesai harus setelah jam mulai.',
            'destination.required_if' => 'Nama klien / lokasi kunjungan wajib diisi untuk kunjungan klien.',
            'documents.required' => 'Dokumen pendukung wajib dilampirkan (surat tugas, bukti kunjungan, dsb.).',
            'documents.min' => 'Dokumen pendukung wajib dilampirkan (surat tugas, bukti kunjungan, dsb.).',
        ]);

        $date = $data['attendance_date'];
        if (AttendanceRecord::where('employee_id', $e->id)->whereDate('attendance_date', $date)->exists()) {
            return response()->json(['message' => 'Anda sudah memiliki catatan absensi pada tanggal tersebut.'], 422);
        }
        if (RemoteAttendanceRequest::where('employee_id', $e->id)->whereDate('attendance_date', $date)->whereIn('status', ['pending', 'approved'])->exists()) {
            return response()->json(['message' => 'Sudah ada pengajuan absensi luar kantor (menunggu/disetujui) pada tanggal tersebut.'], 422);
        }

        $req = DB::transaction(function () use ($r, $e, $data) {
            $req = RemoteAttendanceRequest::create([
                'employee_id' => $e->id, 'attendance_type' => $data['attendance_type'], 'attendance_date' => $data['attendance_date'],
                'start_time' => $data['start_time'] . ':00', 'end_time' => $data['end_time'] . ':00',
                'destination' => $data['destination'] ?? null, 'description' => $data['description'],
                'latitude' => $data['latitude'] ?? null, 'longitude' => $data['longitude'] ?? null,
                'accuracy_meters' => isset($data['accuracy']) ? (int) round($data['accuracy']) : null,
                'status' => 'pending',
            ]);
            foreach ($r->file('documents') as $file) {
                $this->storeDocument($req, $file);
            }
            AuditLog::record($r->user(), 'remote_attendance.submit', $req, ['date' => $data['attendance_date'], 'type' => $data['attendance_type']]);

            return $req;
        });

        return response()->json($req->load(['documents', 'reviewer:id,name'])->shape(), 201);
    }

    /** Karyawan dapat membatalkan pengajuan selama masih menunggu persetujuan. */
    public function cancel(Request $r, int $id)
    {
        $req = $this->own($r, $id);
        if ($req->status !== 'pending') {
            return response()->json(['message' => 'Hanya pengajuan yang masih menunggu yang dapat dibatalkan.'], 422);
        }
        $req->update(['status' => 'cancelled']);
        AuditLog::record($r->user(), 'remote_attendance.cancel', $req);

        return ['message' => 'Pengajuan dibatalkan.'];
    }

    public function document(Request $r, int $id, int $docId)
    {
        $doc = $this->own($r, $id)->documents()->findOrFail($docId);

        return self::download($doc);
    }

    public static function download(RemoteAttendanceDocument $doc)
    {
        abort_unless(Storage::disk('local')->exists($doc->path), 404, 'File tidak ditemukan.');

        return Storage::disk('local')->download($doc->path, $doc->original_name);
    }

    private function storeDocument(RemoteAttendanceRequest $req, $file): RemoteAttendanceDocument
    {
        // Disimpan di storage privat dengan nama acak; hanya metadata di database.
        $path = $file->storeAs('remote-attendance/' . $req->id, Str::random(40) . '.' . $file->getClientOriginalExtension(), 'local');

        return $req->documents()->create([
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200), 'path' => $path,
            'mime' => $file->getMimeType() ?? 'application/octet-stream', 'size' => $file->getSize(),
        ]);
    }
}
