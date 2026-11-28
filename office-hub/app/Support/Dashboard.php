<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\Attendance;
use App\Models\Bill;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\LeaveRequest;
use App\Models\Notice;
use App\Models\Task;
use App\Models\User;

/**
 * Everything the home screen shows, computed per user and per role.
 * The web dashboard and GET /api/dashboard both use this, so the
 * phone and the browser always show the same numbers.
 */
class Dashboard
{
    public static function for(User $u): array
    {
        $today = today();
        $data = ['today' => $today->toDateString(), 'me' => self::me($u)];

        if (Access::can($u, 'hr')) {
            $data['hr'] = self::hr();
        }
        if (Access::can($u, 'finance')) {
            $data['finance'] = self::finance();
        }
        if (Access::can($u, 'office')) {
            $data['office'] = [
                'in_repair' => Asset::where('status', 'repair')->count(),
                'warranty_30' => Asset::where('status', '!=', 'retired')->whereBetween('warranty_until', [$today, $today->copy()->addDays(30)])->count(),
                'assets_total' => Asset::where('status', '!=', 'retired')->count(),
            ];
        }

        $data['approvals'] = self::approvals($u);
        $data['tasks'] = self::tasks($u);
        $data['notices'] = Notice::current()->with('poster')->latest()->limit(5)->get()
            ->map(fn ($n) => ['id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'by' => $n->poster?->name, 'on' => $n->created_at->toDateString()])->all();

        return $data;
    }

    private static function me(User $u): array
    {
        $emp = $u->employee;
        $att = $emp ? Attendance::where('employee_id', $emp->id)->whereDate('date', today())->first() : null;

        return [
            'name' => $u->name, 'role' => $u->role, 'employee_id' => $emp?->id,
            'attendance' => $att ? ['status' => $att->status, 'check_in' => $att->check_in, 'check_out' => $att->check_out] : null,
            'open_tasks' => Task::open()->where('assigned_to', $u->id)->count(),
            'overdue_tasks' => Task::open()->where('assigned_to', $u->id)->whereDate('due_date', '<', today())->count(),
            'pending_leave' => $emp ? LeaveRequest::where('employee_id', $emp->id)->where('status', 'pending')->count() : 0,
            'pending_claims' => Expense::where('submitted_by', $u->id)->where('status', 'pending')->count(),
            'unpaid_claims_amount' => (float) Expense::where('submitted_by', $u->id)->whereIn('status', ['pending', 'approved'])->sum('amount'),
        ];
    }

    private static function hr(): array
    {
        $today = today();
        $active = Employee::active()->count();
        $marks = Attendance::whereDate('date', $today)
            ->whereHas('employee', fn ($q) => $q->where('status', 'active'))
            ->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status')->all();
        $marked = array_sum($marks);

        // Last 7 calendar days (Sundays skipped): share present (incl. WFH, half day as ½).
        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = $today->copy()->subDays($i);
            if ($day->isSunday()) {
                continue;
            }
            $s = Attendance::whereDate('date', $day)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
            $present = ($s['present'] ?? 0) + ($s['wfh'] ?? 0) + 0.5 * ($s['half_day'] ?? 0);
            $trend[] = ['date' => $day->toDateString(), 'label' => $day->format('D j'),
                'present' => $present, 'rate' => $active ? round(100 * $present / $active) : 0];
        }

        return [
            'headcount' => $active,
            'present' => ($marks['present'] ?? 0) + ($marks['wfh'] ?? 0) + ($marks['half_day'] ?? 0),
            'on_leave' => $marks['leave'] ?? 0,
            'absent' => $marks['absent'] ?? 0,
            'not_marked' => max($active - $marked, 0),
            'pending_leave' => LeaveRequest::where('status', 'pending')->count(),
            'joined_this_month' => Employee::whereBetween('date_joined', [$today->copy()->startOfMonth(), $today])->count(),
            'trend' => $trend,
        ];
    }

    private static function finance(): array
    {
        $today = today();
        $m0 = $today->copy()->startOfMonth();
        $byCat = Expense::whereIn('status', ['approved', 'paid', 'pending'])->whereBetween('date', [$m0, $today])
            ->selectRaw('category, sum(amount) total')->groupBy('category')->orderByDesc('total')->pluck('total', 'category');

        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $s = $m0->copy()->subMonths($i);
            $months[] = ['month' => $s->format('Y-m'), 'label' => $s->format('M'),
                'total' => (float) Expense::whereIn('status', ['approved', 'paid'])->whereBetween('date', [$s, $s->copy()->endOfMonth()])->sum('amount')];
        }

        $upcoming = Bill::open()->where('kind', 'payable')->whereDate('due_date', '<=', $today->copy()->addDays(7))
            ->orderBy('due_date')->limit(8)->get()
            ->map(fn ($b) => ['id' => $b->id, 'party' => $b->party, 'ref_no' => $b->ref_no, 'due' => $b->due_date->toDateString(),
                'amount' => (float) $b->amount, 'overdue' => $b->due_date->isBefore($today)])->all();

        return [
            'payable_due_7' => (float) Bill::open()->where('kind', 'payable')->whereBetween('due_date', [$today, $today->copy()->addDays(7)])->sum('amount'),
            'payable_overdue' => (float) Bill::open()->where('kind', 'payable')->whereDate('due_date', '<', $today)->sum('amount'),
            'receivable_open' => (float) Bill::open()->where('kind', 'receivable')->sum('amount'),
            'receivable_overdue' => (float) Bill::open()->where('kind', 'receivable')->whereDate('due_date', '<', $today)->sum('amount'),
            'expense_month' => (float) $byCat->sum(),
            'expense_last_month' => $months[4]['total'] ?? 0,
            'claims_to_pay' => (float) Expense::where('status', 'approved')->sum('amount'),
            'by_category' => $byCat->map(fn ($v, $k) => ['category' => $k, 'label' => \App\Models\Expense::CATEGORIES[$k] ?? $k, 'total' => (float) $v])->values()->all(),
            'months' => $months,
            'upcoming' => $upcoming,
        ];
    }

    private static function approvals(User $u): array
    {
        $out = [];
        if (Access::can($u, 'approve_leave', 'manage')) {
            foreach (LeaveRequest::with('employee')->where('status', 'pending')->orderBy('from_date')->limit(10)->get() as $r) {
                $out[] = ['kind' => 'leave', 'id' => $r->id, 'who' => $r->employee?->name,
                    'what' => LeaveRequest::TYPES[$r->type].' leave · '.Format::days($r->days),
                    'when' => $r->from_date->format('d M').($r->to_date->ne($r->from_date) ? ' – '.$r->to_date->format('d M') : ''),
                    'note' => $r->reason];
            }
        }
        if (Access::can($u, 'approve_expense', 'manage')) {
            foreach (Expense::with('submitter')->where('status', 'pending')->where('submitted_by', '!=', $u->id)->orderBy('date')->limit(10)->get() as $e) {
                $out[] = ['kind' => 'expenses', 'id' => $e->id, 'who' => $e->submitter?->name,
                    'what' => Format::inr($e->amount).' · '.(Expense::CATEGORIES[$e->category] ?? $e->category),
                    'when' => $e->date->format('d M'), 'note' => $e->description];
            }
        }

        return $out;
    }

    private static function tasks(User $u): array
    {
        $q = Task::open()->with('assignee');
        Access::can($u, 'tasks_all')
            ? $q->where(fn ($w) => $w->whereDate('due_date', '<=', today())->orWhere('assigned_to', $u->id))
            : $q->where('assigned_to', $u->id);

        $rows = $q->orderByRaw('due_date is null')->orderBy('due_date')->limit(12)->get();

        return [
            'all_open' => Access::can($u, 'tasks_all') ? Task::open()->count() : null,
            'all_overdue' => Access::can($u, 'tasks_all') ? Task::open()->whereDate('due_date', '<', today())->count() : null,
            'list' => $rows->map(fn ($t) => ['id' => $t->id, 'title' => $t->title, 'area' => $t->area, 'priority' => $t->priority,
                'due' => $t->due_date?->toDateString(), 'state' => $t->task_state, 'assignee' => $t->assignee?->name,
                'mine' => $t->assigned_to === $u->id])->all(),
        ];
    }
}
