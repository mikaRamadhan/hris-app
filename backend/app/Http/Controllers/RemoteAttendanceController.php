<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\RemoteAttendanceDocument;
use App\Models\RemoteAttendanceRequest;
use App\Models\WorkAssignmentLetter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Absensi luar kantor (sisi karyawan): mengajukan WFH / kunjungan klien dengan dokumen pendukung. */
class RemoteAttendanceController extends Controller
{
    private const MAX_PHOTOS = 3;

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
            'assignment_letter_id' => 'nullable|integer',
            'destination' => ['nullable', 'string', 'max:200', Rule::requiredIf(fn () => in_array($r->attendance_type, ['kunjungan_klien', 'tugas_luar'], true) && !$r->filled('assignment_letter_id'))],
            'description' => 'required|string|min:10|max:2000',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
            // Dokumen wajib hanya untuk tugas mendadak (tanpa surat tugas dari HRD): karyawan mengunggah surat keterangan tugasnya sendiri.
            'documents' => [Rule::requiredIf(!$r->filled('assignment_letter_id')), 'array', 'max:' . config('hris.remote_max_documents')],
            'documents.*' => 'required|file|mimes:pdf,jpg,jpeg,png|max:' . config('hris.document_max_kb'),
            // Foto bukti langsung dari kamera, masing-masing dengan waktu & koordinat saat diambil.
            'photos' => 'required|array|min:1|max:' . self::MAX_PHOTOS,
            'photos.*' => 'required|file|mimes:jpg,jpeg,png|max:' . config('hris.document_max_kb'),
            'photo_captured_at' => 'required|array|size:' . count((array) $r->file('photos')),
            'photo_captured_at.*' => 'required|date',
            'photo_latitude' => 'required|array|size:' . count((array) $r->file('photos')),
            'photo_latitude.*' => 'required|numeric|between:-90,90',
            'photo_longitude' => 'required|array|size:' . count((array) $r->file('photos')),
            'photo_longitude.*' => 'required|numeric|between:-180,180',
            'photo_accuracy' => 'nullable|array',
            'photo_accuracy.*' => 'nullable|numeric|min:0',
        ], [
            'attendance_date.after_or_equal' => "Tanggal absensi maksimal $back hari ke belakang.",
            'attendance_date.before_or_equal' => 'Tanggal absensi tidak boleh di masa depan.',
            'end_time.after' => 'Jam selesai harus setelah jam mulai.',
            'destination.required_if' => 'Nama klien / lokasi kunjungan wajib diisi untuk kunjungan klien.',
            'documents.required' => 'Pilih Surat Tugas dari HRD, atau unggah surat keterangan tugas luar bila tugas bersifat mendadak.',
            'photos.required' => 'Foto bukti langsung dari kamera wajib diambil.',
            'photos.min' => 'Foto bukti langsung dari kamera wajib diambil.',
            'photos.max' => 'Maksimal ' . self::MAX_PHOTOS . ' foto bukti.',
            'photo_latitude.required' => 'Lokasi foto tidak tersedia. Izinkan akses lokasi lalu ambil foto ulang.',
            'photo_longitude.required' => 'Lokasi foto tidak tersedia. Izinkan akses lokasi lalu ambil foto ulang.',
            'photo_latitude.size' => 'Data lokasi foto tidak lengkap. Ambil foto ulang.',
            'photo_longitude.size' => 'Data lokasi foto tidak lengkap. Ambil foto ulang.',
            'photo_captured_at.size' => 'Data waktu foto tidak lengkap. Ambil foto ulang.',
        ]);

        // Waktu pengambilan foto harus wajar terhadap waktu server (foto harus diambil "sekarang", bukan lama/ dari arsip).
        $skew = config('hris.remote_photo_max_skew_minutes');
        foreach ($data['photo_captured_at'] as $at) {
            if (abs(Carbon::parse($at)->diffInMinutes(now(), false)) > $skew) {
                return response()->json(['message' => "Waktu foto tidak sesuai dengan waktu server (selisih lebih dari $skew menit). Periksa jam perangkat Anda lalu ambil foto ulang."], 422);
            }
        }

        $date = $data['attendance_date'];
        $letter = null;
        if (!empty($data['assignment_letter_id'])) {
            $letter = WorkAssignmentLetter::where('employee_id', $e->id)->where('status', 'active')->find($data['assignment_letter_id']);
            if (!$letter) {
                return response()->json(['message' => 'Surat tugas tidak ditemukan, bukan milik Anda, atau sudah dibatalkan.'], 422);
            }
            if ($date < $letter->start_date->toDateString() || $date > $letter->end_date->toDateString()) {
                return response()->json(['message' => 'Tanggal absensi di luar masa berlaku surat tugas (' . $letter->start_date->toDateString() . ' s/d ' . $letter->end_date->toDateString() . ').'], 422);
            }
        }
        if (AttendanceRecord::where('employee_id', $e->id)->whereDate('attendance_date', $date)->exists()) {
            return response()->json(['message' => 'Anda sudah memiliki catatan absensi pada tanggal tersebut.'], 422);
        }
        if (RemoteAttendanceRequest::where('employee_id', $e->id)->whereDate('attendance_date', $date)->whereIn('status', ['pending', 'approved'])->exists()) {
            return response()->json(['message' => 'Sudah ada pengajuan absensi luar kantor (menunggu/disetujui) pada tanggal tersebut.'], 422);
        }

        $req = DB::transaction(function () use ($r, $e, $data, $letter) {
            // Lokasi pengajuan diambil dari foto pertama bila tidak dikirim terpisah.
            $data['latitude'] ??= $data['photo_latitude'][0];
            $data['longitude'] ??= $data['photo_longitude'][0];
            $data['accuracy'] ??= $data['photo_accuracy'][0] ?? null;
            $req = RemoteAttendanceRequest::create([
                'employee_id' => $e->id, 'attendance_type' => $data['attendance_type'], 'attendance_date' => $data['attendance_date'],
                'start_time' => $data['start_time'] . ':00', 'end_time' => $data['end_time'] . ':00',
                'assignment_letter_id' => $letter?->id, 'letter_source' => $letter ? 'issued' : 'upload',
                'destination' => ($data['destination'] ?? null) ?: $letter?->destination, 'description' => $data['description'],
                'latitude' => $data['latitude'] ?? null, 'longitude' => $data['longitude'] ?? null,
                'accuracy_meters' => isset($data['accuracy']) ? (int) round($data['accuracy']) : null,
                'status' => 'pending',
            ]);
            foreach ((array) $r->file('documents') as $file) {
                $this->storeDocument($req, $file);
            }
            foreach (array_values($r->file('photos')) as $i => $file) {
                $this->storeDocument($req, $file, [
                    'kind' => RemoteAttendanceDocument::KIND_PHOTO,
                    'captured_at' => Carbon::parse($data['photo_captured_at'][$i])->setTimezone(config('app.timezone')),
                    'latitude' => $data['photo_latitude'][$i], 'longitude' => $data['photo_longitude'][$i],
                    'accuracy_meters' => isset($data['photo_accuracy'][$i]) ? (int) round($data['photo_accuracy'][$i]) : null,
                ]);
            }
            AuditLog::record($r->user(), 'remote_attendance.submit', $req, ['date' => $data['attendance_date'], 'type' => $data['attendance_type'], 'photos' => count($data['photo_captured_at']), 'letter' => $letter?->letter_number]);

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

    /** Karyawan dapat menghapus pengajuan yang masih menunggu atau sudah dibatalkan. Pengajuan yang sudah diproses HRD tidak dapat dihapus. */
    public function destroy(Request $r, int $id)
    {
        $req = $this->own($r, $id);
        if (!in_array($req->status, ['pending', 'cancelled'], true)) {
            return response()->json(['message' => 'Hanya pengajuan yang menunggu atau dibatalkan yang dapat dihapus.'], 422);
        }
        AuditLog::record($r->user(), 'remote_attendance.delete', $req, ['date' => $req->attendance_date->toDateString(), 'status' => $req->status]);
        self::purge($req);

        return ['message' => 'Pengajuan dihapus.'];
    }

    /** Menghapus pengajuan beserta seluruh berkas (dokumen & foto bukti) dari database dan storage privat. */
    public static function purge(RemoteAttendanceRequest $req): void
    {
        $id = $req->id;
        DB::transaction(function () use ($req) {
            $req->documents()->delete();
            $req->delete();
        });
        Storage::disk('local')->deleteDirectory('remote-attendance/' . $id);
    }

    /** Surat tugas aktif milik karyawan yang masih dapat dipakai untuk absensi (termasuk yang tanggalnya masih dalam batas mundur). */
    public function letters(Request $r)
    {
        $e = $this->employee($r);
        $from = now(config('hris.timezone'))->subDays(config('hris.remote_backdate_days'))->toDateString();

        return WorkAssignmentLetter::with(['issuer:id,name', 'employee:id,full_name,employee_number'])->where('employee_id', $e->id)->where('status', 'active')
            ->where('end_date', '>=', $from)->orderBy('start_date')->get()->map(fn (WorkAssignmentLetter $l) => $l->shape())->values();
    }

    public function letterFile(Request $r, int $id)
    {
        $letter = WorkAssignmentLetter::where('employee_id', $this->employee($r)->id)->findOrFail($id);

        return Hrd\AssignmentLetterController::download($letter);
    }

    /** Waktu server (acuan watermark foto), sehingga jam perangkat yang salah tidak memengaruhi bukti. */
    public function serverTime()
    {
        return ['now' => now()->toIso8601String(), 'timezone' => config('hris.timezone'), 'local' => now(config('hris.timezone'))->format('Y-m-d H:i:s')];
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

    private function storeDocument(RemoteAttendanceRequest $req, $file, array $extra = []): RemoteAttendanceDocument
    {
        // Disimpan di storage privat dengan nama acak; hanya metadata di database.
        $ext = $file->guessExtension() ?: $file->getClientOriginalExtension();
        $path = $file->storeAs('remote-attendance/' . $req->id, Str::random(40) . '.' . $ext, 'local');

        return $req->documents()->create($extra + [
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200), 'path' => $path,
            'mime' => $file->getMimeType() ?? 'application/octet-stream', 'size' => $file->getSize(),
        ]);
    }
}
