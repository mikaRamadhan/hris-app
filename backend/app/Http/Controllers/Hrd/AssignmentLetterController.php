<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeNotification;
use App\Models\WorkAssignmentLetter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Penerbitan Surat Keterangan Tugas Luar Kantor oleh HRD (atau Admin atas arahan HRD). */
class AssignmentLetterController extends Controller
{
    private function query()
    {
        return WorkAssignmentLetter::with(['employee:id,full_name,employee_number', 'issuer:id,name'])->withCount('requests');
    }

    /** Daftar karyawan aktif untuk pilihan penerima surat. */
    public function employees()
    {
        return Employee::where('is_active', true)->orderBy('full_name')->get(['id', 'full_name', 'employee_number']);
    }

    public function index(Request $r)
    {
        $today = now(config('hris.timezone'))->toDateString();

        return $this->query()
            ->when($r->q, fn ($q, $v) => $q->where(fn ($w) => $w->where('letter_number', 'like', "%$v%")->orWhere('destination', 'like', "%$v%")
                ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', "%$v%")->orWhere('employee_number', 'like', "%$v%"))))
            ->when($r->employee_id, fn ($q, $v) => $q->where('employee_id', $v))
            ->when($r->status, fn ($q, $v) => match ($v) {
                'cancelled' => $q->where('status', 'cancelled'),
                'upcoming' => $q->where('status', 'active')->where('start_date', '>', $today),
                'active' => $q->where('status', 'active')->where('start_date', '<=', $today)->where('end_date', '>=', $today),
                'expired' => $q->where('status', 'active')->where('end_date', '<', $today),
                default => $q,
            })
            ->latest('id')->paginate(15)->through(fn (WorkAssignmentLetter $x) => $x->shape());
    }

    public function show(int $id)
    {
        return $this->query()->findOrFail($id)->shape();
    }

    private function rules(?int $ignoreId = null): array
    {
        return [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'letter_number' => ['nullable', 'string', 'max:60', Rule::unique('work_assignment_letters', 'letter_number')->ignore($ignoreId)],
            'destination' => 'required|string|max:200',
            'purpose' => 'required|string|min:5|max:2000',
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:' . config('hris.document_max_kb'),
        ];
    }

    private const MESSAGES = [
        'employee_id.required' => 'Pilih karyawan penerima surat tugas.',
        'employee_id.exists' => 'Karyawan tidak ditemukan atau tidak aktif.',
        'letter_number.unique' => 'Nomor surat sudah dipakai.',
        'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        'purpose.min' => 'Keperluan minimal 5 karakter.',
    ];

    public function store(Request $r)
    {
        $data = $r->validate($this->rules(), self::MESSAGES);

        $letter = DB::transaction(function () use ($r, $data) {
            $letter = WorkAssignmentLetter::create([
                'letter_number' => trim($data['letter_number'] ?? '') ?: WorkAssignmentLetter::nextNumber(),
                'employee_id' => $data['employee_id'], 'destination' => $data['destination'], 'purpose' => $data['purpose'],
                'start_date' => $data['start_date'], 'end_date' => $data['end_date'], 'status' => 'active', 'issued_by' => $r->user()->id,
            ]);
            if ($r->hasFile('file')) {
                $this->saveFile($letter, $r->file('file'));
            }
            AuditLog::record($r->user(), 'assignment_letter.create', $letter, ['number' => $letter->letter_number, 'employee_id' => $letter->employee_id]);
            EmployeeNotification::forLetter($letter, 'letter_issued');

            return $letter;
        });

        return response()->json($this->query()->findOrFail($letter->id)->shape(), 201);
    }

    /** Diubah lewat POST (multipart/form-data tidak terbaca pada PUT di PHP). */
    public function update(Request $r, int $id)
    {
        $letter = WorkAssignmentLetter::withCount('requests')->findOrFail($id);
        if ($letter->status === 'cancelled') {
            return response()->json(['message' => 'Surat yang sudah dibatalkan tidak dapat diubah.'], 422);
        }
        $data = $r->validate($this->rules($id), self::MESSAGES);

        if ($letter->requests_count > 0) {
            if ((int) $data['employee_id'] !== $letter->employee_id) {
                return response()->json(['message' => 'Penerima tidak dapat diganti karena surat sudah dipakai pada pengajuan absensi.'], 422);
            }
            if ($letter->requests()->where(fn ($q) => $q->whereDate('attendance_date', '<', $data['start_date'])->orWhereDate('attendance_date', '>', $data['end_date']))->exists()) {
                return response()->json(['message' => 'Masa berlaku baru tidak mencakup tanggal pengajuan absensi yang sudah memakai surat ini.'], 422);
            }
        }

        $oldEmployee = $letter->employee_id;
        DB::transaction(function () use ($r, $letter, $data, $oldEmployee) {
            $letter->update([
                'letter_number' => trim($data['letter_number'] ?? '') ?: $letter->letter_number, 'employee_id' => $data['employee_id'],
                'destination' => $data['destination'], 'purpose' => $data['purpose'], 'start_date' => $data['start_date'], 'end_date' => $data['end_date'],
            ]);
            if ($r->hasFile('file')) {
                $this->saveFile($letter, $r->file('file'));
            } elseif ($r->boolean('remove_file') && $letter->file_path) {
                Storage::disk('local')->deleteDirectory('assignment-letters/' . $letter->id);
                $letter->update(['file_path' => null, 'file_name' => null, 'file_mime' => null, 'file_size' => null]);
            }
            AuditLog::record($r->user(), 'assignment_letter.update', $letter, ['number' => $letter->letter_number]);
            // Penerima berganti -> penerima baru mendapat surat baru; selain itu penerima yang sama diberi tahu ada perubahan.
            EmployeeNotification::forLetter($letter->refresh(), $oldEmployee != $letter->employee_id ? 'letter_issued' : 'letter_updated');
        });

        return $this->query()->findOrFail($id)->shape();
    }

    public function cancel(Request $r, int $id)
    {
        $data = $r->validate(['reason' => 'required|string|max:1000'], ['reason.required' => 'Alasan pembatalan wajib diisi.']);
        $letter = WorkAssignmentLetter::findOrFail($id);
        if ($letter->status === 'cancelled') {
            return response()->json(['message' => 'Surat sudah dibatalkan.'], 422);
        }
        $letter->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => $data['reason']]);
        AuditLog::record($r->user(), 'assignment_letter.cancel', $letter, ['number' => $letter->letter_number]);
        EmployeeNotification::forLetter($letter->refresh(), 'letter_cancelled');

        return $this->query()->findOrFail($id)->shape();
    }

    public function destroy(Request $r, int $id)
    {
        $letter = WorkAssignmentLetter::withCount('requests')->findOrFail($id);
        if ($letter->requests_count > 0) {
            return response()->json(['message' => 'Surat sudah dipakai pada pengajuan absensi sehingga tidak dapat dihapus. Gunakan "Batalkan surat".'], 422);
        }
        AuditLog::record($r->user(), 'assignment_letter.delete', $letter, ['number' => $letter->letter_number]);
        $letter->delete();
        Storage::disk('local')->deleteDirectory('assignment-letters/' . $id);

        return ['message' => 'Surat tugas dihapus.'];
    }

    public function file(int $id)
    {
        return self::download(WorkAssignmentLetter::findOrFail($id));
    }

    public static function download(WorkAssignmentLetter $letter)
    {
        abort_unless($letter->file_path && Storage::disk('local')->exists($letter->file_path), 404, 'Lampiran surat tidak ditemukan.');

        return Storage::disk('local')->download($letter->file_path, $letter->file_name);
    }

    private function saveFile(WorkAssignmentLetter $letter, $file): void
    {
        if ($letter->file_path) {
            Storage::disk('local')->delete($letter->file_path);
        }
        $ext = $file->guessExtension() ?: $file->getClientOriginalExtension();
        $path = $file->storeAs('assignment-letters/' . $letter->id, Str::random(40) . '.' . $ext, 'local');
        $letter->update([
            'file_path' => $path, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'file_mime' => $file->getMimeType() ?? 'application/octet-stream', 'file_size' => $file->getSize(),
        ]);
    }
}
