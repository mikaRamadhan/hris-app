<?php

namespace App\Http\Controllers;

use App\Models\EmployeeNotification;
use Illuminate\Http\Request;

/** Notifikasi karyawan: daftar surat tugas luar kantor dari HRD. */
class EmployeeNotificationController extends Controller
{
    private function employee(Request $r)
    {
        $e = $r->user()->employee()->first();
        abort_unless($e && $e->is_active, 403, 'Data karyawan tidak ditemukan atau tidak aktif.');

        return $e;
    }

    public function index(Request $r)
    {
        return EmployeeNotification::with(['letter.employee:id,full_name,employee_number', 'letter.issuer:id,name'])
            ->where('employee_id', $this->employee($r)->id)
            ->when($r->filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->latest('id')->paginate(10)->through(fn (EmployeeNotification $n) => $n->shape());
    }

    public function unreadCount(Request $r)
    {
        return ['count' => EmployeeNotification::where('employee_id', $this->employee($r)->id)->whereNull('read_at')->count()];
    }

    public function read(Request $r, int $id)
    {
        EmployeeNotification::where('employee_id', $this->employee($r)->id)->whereNull('read_at')->where('id', $id)->update(['read_at' => now()]);

        return ['message' => 'Ditandai dibaca.'];
    }

    public function readAll(Request $r)
    {
        EmployeeNotification::where('employee_id', $this->employee($r)->id)->whereNull('read_at')->update(['read_at' => now()]);

        return ['message' => 'Semua notifikasi ditandai dibaca.'];
    }
}
