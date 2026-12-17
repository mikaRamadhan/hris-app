<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLocation;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\EmployeeFaceProfile;
use App\Models\RemoteAttendanceRequest;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Area karyawan: profil, registrasi wajah, absensi. */
class EmployeeAreaController extends Controller
{
    private function employee(Request $r)
    {
        $e = $r->user()->employee()->with(['department:id,name', 'position:id,name', 'status:id,name', 'faceProfile'])->first();
        abort_unless($e && $e->is_active, 403, 'Data karyawan tidak ditemukan atau tidak aktif.');

        return $e;
    }

    public function me(Request $r)
    {
        $e = $this->employee($r);
        $today = AttendanceRecord::where('employee_id', $e->id)->whereDate('attendance_date', today())->first();

        return [
            'employee' => $e->makeHidden('faceProfile'),
            'face_registered' => (bool) ($e->faceProfile && $e->faceProfile->is_active),
            'face_registered_at' => $e->faceProfile?->registered_at,
            'face_photo' => $this->facePhotoDataUrl($e),
            'today' => $today,
            'locations' => AttendanceLocation::where('is_active', true)->get(['id', 'location_name', 'latitude', 'longitude', 'radius_meters']),
            'server_time' => now()->toIso8601String(),
            'face_threshold' => config('hris.face_threshold'),
        ];
    }

    /** Foto registrasi wajah sebagai data URL (disimpan di disk privat, hanya dikirim ke pemiliknya). */
    private function facePhotoDataUrl($e): ?string
    {
        $path = $e->faceProfile?->photo_path;
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:image/jpeg;base64,'.base64_encode(Storage::disk('local')->get($path));
    }

    private function descriptorRules(): array
    {
        return ['descriptor' => 'required|array|size:128', 'descriptor.*' => 'required|numeric|between:-5,5'];
    }

    public function registerFace(Request $r)
    {
        $e = $this->employee($r);
        $data = $r->validate($this->descriptorRules() + [
            'consent' => 'accepted',
            'photo' => ['nullable', 'string', 'max:900000', 'regex:/^data:image\/jpeg;base64,[A-Za-z0-9+\/=]+$/'],
        ]);

        $existing = $e->faceProfile;
        $now = now();

        // Simpan foto registrasi (JPEG) di disk privat (storage/app/private/face-photos).
        $photoPath = $existing?->photo_path;
        if (! empty($data['photo'])) {
            $bin = base64_decode(substr($data['photo'], strlen('data:image/jpeg;base64,')), true);
            $info = $bin ? @getimagesizefromstring($bin) : false;
            abort_unless($info && $info[2] === IMAGETYPE_JPEG && strlen($bin) <= 600000, 422, 'Foto tidak valid.');
            $newPath = 'face-photos/'.$e->id.'.jpg';
            Storage::disk('local')->put($newPath, $bin);
            $photoPath = $newPath;
        }

        EmployeeFaceProfile::updateOrCreate(['employee_id' => $e->id], [
            'photo_path' => $photoPath,
            'face_embedding' => array_map('floatval', $data['descriptor']),
            'model_version' => 'face-api-128d',
            'consented_at' => $now,
            'registered_at' => $existing?->registered_at ?? $now,
            'last_updated_at' => $now,
            'is_active' => true,
        ]);
        AuditLog::record($r->user(), $existing ? 'face.update' : 'face.register', $e);

        return response()->json(['message' => 'Wajah berhasil didaftarkan.'], 201);
    }

    /** Hak subjek data: karyawan dapat menghapus template wajahnya sendiri. */
    public function deleteFace(Request $r)
    {
        $e = $this->employee($r);
        if ($path = $e->faceProfile?->photo_path) {
            Storage::disk('local')->delete($path);
        }
        $e->faceProfile?->delete();
        AuditLog::record($r->user(), 'face.delete', $e);

        return ['message' => 'Data wajah dihapus.'];
    }

    public function attend(Request $r, string $type, AttendanceService $service)
    {
        abort_unless(in_array($type, ['check-in', 'check-out'], true), 404);
        $e = $this->employee($r);
        $data = $r->validate($this->descriptorRules() + [
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
            'liveness_passed' => 'required|boolean',
        ]);

        $record = $service->process($e, str_replace('-', '_', $type), $data, $r);

        return response()->json([
            'message' => $type === 'check-in' ? 'Check-in berhasil.' : 'Check-out berhasil.',
            'record' => $record->load('location:id,location_name'),
        ]);
    }

    public function history(Request $r)
    {
        $e = $this->employee($r);
        $month = $r->query('month');
        $status = $r->query('status');

        return AttendanceRecord::with(['location:id,location_name', 'remoteRequest:id,attendance_type,destination'])
            ->where('employee_id', $e->id)
            ->when($month && preg_match('/^\d{4}-\d{2}$/', $month), function ($q) use ($month) {
                [$y, $m] = explode('-', $month);
                $q->whereYear('attendance_date', (int) $y)->whereMonth('attendance_date', (int) $m);
            })
            ->when($status && in_array($status, ['completed', 'checked_in', 'remote'], true), fn ($q) => $q->where('attendance_status', $status))
            ->orderByDesc('attendance_date')
            ->paginate(15);
    }

    public function stats(Request $r)
    {
        $e = $this->employee($r);
        $tz = config('hris.timezone', 'Asia/Jakarta');
        $nowLocal = Carbon::now($tz);

        $monthsId = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $daysId = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

        $allDates = AttendanceRecord::where('employee_id', $e->id)
            ->orderByDesc('attendance_date')
            ->pluck('attendance_date');

        $monthCounts = [];
        foreach ($allDates as $d) {
            $ym = $d->format('Y-m');
            $monthCounts[$ym] = ($monthCounts[$ym] ?? 0) + 1;
        }
        krsort($monthCounts);

        $availableMonths = [];
        foreach ($monthCounts as $ym => $count) {
            [$y, $m] = explode('-', $ym);
            $availableMonths[] = [
                'value' => $ym,
                'label' => ($monthsId[(int) $m] ?? $m) . ' ' . $y,
                'count' => $count,
            ];
        }

        $requested = $r->query('month');
        if ($requested === 'all') {
            $selectedMonth = 'all';
        } elseif (is_string($requested) && preg_match('/^\d{4}-\d{2}$/', $requested)) {
            $selectedMonth = $requested;
        } else {
            $selectedMonth = $availableMonths[0]['value'] ?? $nowLocal->format('Y-m');
        }

        $query = AttendanceRecord::with(['location:id,location_name', 'remoteRequest:id,attendance_type,destination'])
            ->where('employee_id', $e->id)
            ->orderBy('attendance_date');

        $calendar = null;
        $workDaysInMonth = null;
        $workDaysElapsed = null;

        if ($selectedMonth !== 'all') {
            [$y, $m] = array_map('intval', explode('-', $selectedMonth));
            $query->whereYear('attendance_date', $y)->whereMonth('attendance_date', $m);

            $startOfMonth = Carbon::create($y, $m, 1, 0, 0, 0, $tz);
            $daysInMonth = $startOfMonth->daysInMonth;
            $workDaysInMonth = 0;
            $workDaysElapsed = 0;
            $isCurrentMonth = $selectedMonth === $nowLocal->format('Y-m');

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $cur = Carbon::create($y, $m, $day, 0, 0, 0, $tz);
                if (!$cur->isWeekend()) {
                    $workDaysInMonth++;
                    if (!$isCurrentMonth || $day <= $nowLocal->day) {
                        $workDaysElapsed++;
                    }
                }
            }

            $calendar = [
                'year' => $y,
                'month' => $m,
                'label' => ($monthsId[$m] ?? $m) . ' ' . $y,
                'days_in_month' => $daysInMonth,
                'first_weekday' => $startOfMonth->dayOfWeekIso, // 1=Mon .. 7=Sun
            ];
        }

        $records = $query->get();

        $total = $records->count();
        $completed = 0;
        $checkedInOnly = 0;
        $remote = 0;
        $onTime = 0;
        $tolerance = 0;
        $late = 0;
        $noCheckIn = 0;
        $normalOut = 0;
        $earlyLeave = 0;
        $noCheckOut = 0;

        $totalWorkMinutes = 0;
        $workDaysWithDuration = 0;
        $inMinutesList = [];
        $outMinutesList = [];
        $daily = [];

        foreach ($records as $rec) {
            if ($rec->attendance_status === 'completed') {
                $completed++;
            } elseif ($rec->attendance_status === 'remote') {
                $remote++;
            } else {
                $checkedInOnly++;
            }

            $inLocal = $rec->check_in_at ? $rec->check_in_at->copy()->setTimezone($tz) : null;
            $outLocal = $rec->check_out_at ? $rec->check_out_at->copy()->setTimezone($tz) : null;

            if ($inLocal) {
                $inMinutesList[] = ($inLocal->hour * 60) + $inLocal->minute;
                if ($rec->check_in_status === 'on_time') {
                    $onTime++;
                } elseif ($rec->check_in_status === 'tolerance') {
                    $tolerance++;
                } elseif ($rec->check_in_status === 'late') {
                    $late++;
                } elseif ($rec->attendance_source === 'remote') {
                    $onTime++;
                }
            } else {
                $noCheckIn++;
            }

            if ($outLocal) {
                $outMinutesList[] = ($outLocal->hour * 60) + $outLocal->minute;
                if ($rec->check_out_status === 'early_leave') {
                    $earlyLeave++;
                } else {
                    $normalOut++;
                }
            } else {
                $noCheckOut++;
            }

            $workMins = null;
            if ($inLocal && $outLocal && $outLocal->greaterThan($inLocal)) {
                $workMins = (int) $inLocal->diffInMinutes($outLocal);
                $totalWorkMinutes += $workMins;
                $workDaysWithDuration++;
            }

            $locLabel = $rec->location?->location_name;
            if (!$locLabel && $rec->remoteRequest) {
                $typeName = RemoteAttendanceRequest::TYPES[$rec->remoteRequest->attendance_type] ?? 'Luar kantor';
                $locLabel = $typeName . ($rec->remoteRequest->destination ? ' - ' . $rec->remoteRequest->destination : '');
            }

            $dateCarbon = Carbon::parse($rec->attendance_date->toDateString(), $tz);
            $daily[] = [
                'date' => $rec->attendance_date->toDateString(),
                'day' => $daysId[$dateCarbon->dayOfWeek] ?? '',
                'day_num' => $dateCarbon->day,
                'is_weekend' => $dateCarbon->isWeekend(),
                'check_in' => $inLocal?->format('H:i'),
                'check_in_sec' => $inLocal?->format('H:i:s'),
                'check_out' => $outLocal?->format('H:i'),
                'check_out_sec' => $outLocal?->format('H:i:s'),
                'check_in_minutes' => $inLocal ? (($inLocal->hour * 60) + $inLocal->minute) : null,
                'work_minutes' => $workMins,
                'check_in_status' => $rec->check_in_status ?? ($rec->attendance_source === 'remote' ? 'on_time' : null),
                'check_out_status' => $rec->check_out_status,
                'attendance_status' => $rec->attendance_status,
                'attendance_source' => $rec->attendance_source,
                'location' => $locLabel ?: '-',
                'notes' => $rec->notes,
            ];
        }

        $formatAvgTime = static function (array $mins): ?string {
            if (!count($mins)) {
                return null;
            }
            $avg = (int) round(array_sum($mins) / count($mins));

            return sprintf('%02d:%02d', intdiv($avg, 60), $avg % 60);
        };

        $withCheckIn = $onTime + $tolerance + $late;

        return [
            'employee' => [
                'full_name' => $e->full_name,
                'employee_number' => $e->employee_number,
                'department' => $e->department?->name,
                'position' => $e->position?->name,
            ],
            'selected_month' => $selectedMonth,
            'available_months' => $availableMonths,
            'calendar' => $calendar,
            'summary' => [
                'total_records' => $total,
                'completed' => $completed,
                'checked_in_only' => $checkedInOnly,
                'remote' => $remote,
                'on_time' => $onTime,
                'tolerance' => $tolerance,
                'late' => $late,
                'no_check_in' => $noCheckIn,
                'normal_out' => $normalOut,
                'early_leave' => $earlyLeave,
                'no_check_out' => $noCheckOut,
                'total_work_minutes' => $totalWorkMinutes,
                'avg_work_minutes' => $workDaysWithDuration > 0 ? (int) round($totalWorkMinutes / $workDaysWithDuration) : 0,
                'work_days_with_duration' => $workDaysWithDuration,
                'avg_check_in' => $formatAvgTime($inMinutesList),
                'avg_check_out' => $formatAvgTime($outMinutesList),
                'on_time_rate' => $withCheckIn > 0 ? round(($onTime / $withCheckIn) * 100, 1) : 0,
                'punctuality_rate' => $withCheckIn > 0 ? round((($onTime + $tolerance) / $withCheckIn) * 100, 1) : 0,
                'completion_rate' => $total > 0 ? round((($completed + $remote) / $total) * 100, 1) : 0,
                'work_days_in_month' => $workDaysInMonth,
                'work_days_elapsed' => $workDaysElapsed,
                'attendance_rate' => ($workDaysElapsed && $workDaysElapsed > 0) ? min(100, round(($total / $workDaysElapsed) * 100, 1)) : null,
            ],
            'daily' => $selectedMonth === 'all' ? array_slice($daily, -31) : $daily,
        ];
    }
}
