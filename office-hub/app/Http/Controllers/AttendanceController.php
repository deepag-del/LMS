<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class AttendanceController extends Controller
{
    /** HR: daily register for all active staff. Everyone else: own month. */
    public function index(Request $request)
    {
        $u = $request->user();
        if (! Access::can($u, 'hr')) {
            return $this->mine($request);
        }
        $date = $this->date($request->query('date'));
        $dept = $request->integer('department_id') ?: null;
        $employees = Employee::active()->with('department')
            ->when($dept, fn ($q) => $q->where('department_id', $dept))->orderBy('name')->get();
        $marks = Attendance::whereDate('date', $date)->whereIn('employee_id', $employees->pluck('id'))->get()->keyBy('employee_id');

        return view('attendance.register', [
            'date' => $date, 'employees' => $employees, 'marks' => $marks, 'dept' => $dept,
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
            'canEdit' => Access::can($u, 'hr', 'manage'),
        ]);
    }

    public function save(Request $request)
    {
        abort_unless(Access::can($request->user(), 'hr', 'manage'), 403);
        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'status' => 'array',
            'status.*' => ['nullable', Rule::in(array_keys(Attendance::STATUSES))],
        ]);
        $n = 0;
        foreach ($data['status'] ?? [] as $empId => $status) {
            if (! $status || ! Employee::whereKey($empId)->exists()) {
                continue;
            }
            Attendance::updateOrCreate(['employee_id' => (int) $empId, 'date' => $data['date']], ['status' => $status]);
            $n++;
        }

        return back()->with('ok', "Saved attendance for {$n} ".str('person')->plural($n).'.');
    }

    /** Month summary per employee — for payroll. */
    public function report(Request $request)
    {
        abort_unless(Access::can($request->user(), 'hr'), 403);
        $month = $this->month($request->query('month'));
        $end = $month->copy()->endOfMonth()->min(today());
        $rows = Attendance::whereBetween('date', [$month, $month->copy()->endOfMonth()])
            ->selectRaw('employee_id, status, count(*) n')->groupBy('employee_id', 'status')->get()
            ->groupBy('employee_id')->map(fn ($g) => $g->pluck('n', 'status'));
        $workdays = 0;
        for ($d = $month->copy(); $d->lte($end); $d->addDay()) {
            $workdays += $d->isSunday() ? 0 : 1;
        }

        return view('attendance.report', [
            'month' => $month, 'rows' => $rows, 'workdays' => $workdays,
            'employees' => Employee::active()->with('department')->orderBy('name')->get(),
        ]);
    }

    public function mine(Request $request)
    {
        $emp = $request->user()->employee;
        $month = $this->month($request->query('month'));
        $marks = $emp ? Attendance::where('employee_id', $emp->id)
            ->whereBetween('date', [$month, $month->copy()->endOfMonth()])->get()->keyBy(fn ($a) => $a->date->toDateString()) : collect();

        return view('attendance.mine', ['emp' => $emp, 'month' => $month, 'marks' => $marks]);
    }

    public function check(Request $request, string $dir)
    {
        $result = self::punch($request->user(), $dir);

        return back()->with($result['ok'] ? 'ok' : 'error', $result['message']);
    }

    /** Shared by web and API: check-in / check-out for the signed-in person. */
    public static function punch($user, string $dir): array
    {
        $emp = $user->employee;
        if (! $emp) {
            return ['ok' => false, 'message' => 'Your sign-in is not linked to an employee record. Ask HR.'];
        }
        $row = Attendance::firstOrNew(['employee_id' => $emp->id, 'date' => today()->toDateString()]);
        $now = now()->format('H:i:s');
        if ($dir === 'in') {
            if ($row->check_in) {
                return ['ok' => false, 'message' => 'Already checked in at '.substr($row->check_in, 0, 5).'.'];
            }
            $row->fill(['check_in' => $now, 'status' => $row->status && $row->status !== 'absent' ? $row->status : 'present'])->save();

            return ['ok' => true, 'message' => 'Checked in at '.substr($now, 0, 5).'. Have a good day!', 'attendance' => $row];
        }
        if (! $row->check_in) {
            return ['ok' => false, 'message' => 'Check in first.'];
        }
        $row->update(['check_out' => $now]);

        return ['ok' => true, 'message' => 'Checked out at '.substr($now, 0, 5).'.', 'attendance' => $row];
    }

    private function date(?string $v): Carbon
    {
        try {
            $d = $v ? Carbon::parse($v)->startOfDay() : today();
        } catch (\Throwable) {
            $d = today();
        }

        return $d->gt(today()) ? today() : $d;
    }

    private function month(?string $v): Carbon
    {
        try {
            return $v ? Carbon::createFromFormat('Y-m', $v)->startOfMonth() : today()->startOfMonth();
        } catch (\Throwable) {
            return today()->startOfMonth();
        }
    }
}
