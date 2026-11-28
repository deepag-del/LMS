<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\Attendance;
use App\Models\Bill;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\LeaveRequest;
use App\Models\Notice;
use App\Models\Task;
use App\Models\User;
use App\Models\Vendor;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;

/**
 * The module registry. Every list / form / detail screen in the app is
 * generated from these definitions by ResourceController, so adding a
 * field or a module is usually a change here plus a migration.
 *
 * Keys:
 *  title, singular, group (menu section), icon, model, area (Access area),
 *  manage_area (areas allowed to add/edit; default [area])
 *  self      self-service for users without area access:
 *              create (bool), scope fn($query,$user), own fn($row,$user) => may edit/delete
 *  fields    name => [label, type, rules, options, only ('area' or 'area:manage' needed to see/set it), hint]
 *  columns   [key, label, format?]   format: link|money|date|badge|option|datetime
 *  defaults  fn($user) => values forced on create
 *  saving    fn(array $data, ?$row, $user) => array  (derived values)
 *  guard     fn($user) => ?string  reason the user cannot create (null = ok)
 *  actions   name => [label, tone, can fn($row,$user), run fn($row,$user) => message]
 */
class Resources
{
    public static function all(): array
    {
        return [
            // ───────────────────────────── HR ─────────────────────────────
            'employees' => [
                'title' => 'Employees', 'singular' => 'Employee', 'group' => 'HR', 'icon' => 'users',
                'model' => Employee::class, 'area' => 'hr', 'with' => ['department', 'user'],
                'order' => ['name', 'asc'], 'search' => ['name', 'code', 'email', 'phone', 'designation'],
                'filters' => [
                    'status' => ['label' => 'Status', 'options' => ['active' => 'Active', 'left' => 'Left']],
                    'department_id' => ['label' => 'Department', 'options' => fn () => Department::orderBy('name')->pluck('name', 'id')->all()],
                ],
                'columns' => [['code', 'Code'], ['name', 'Name', 'link'], ['department.name', 'Department'],
                    ['designation', 'Designation'], ['phone', 'Phone'], ['status', 'Status', 'badge']],
                'fields' => [
                    'code' => ['label' => 'Employee code', 'rules' => 'required|string|max:20|unique:employees,code,{id}'],
                    'name' => ['label' => 'Full name', 'rules' => 'required|string|max:120'],
                    'email' => ['label' => 'Email', 'type' => 'email', 'rules' => 'nullable|email|max:150|unique:employees,email,{id}'],
                    'phone' => ['label' => 'Mobile', 'rules' => 'nullable|string|max:20'],
                    'department_id' => ['label' => 'Department', 'type' => 'select', 'options' => fn () => Department::orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:departments,id'],
                    'designation' => ['label' => 'Designation', 'rules' => 'nullable|string|max:80'],
                    'date_joined' => ['label' => 'Date joined', 'type' => 'date', 'rules' => 'nullable|date'],
                    'monthly_ctc' => ['label' => 'Monthly CTC (₹)', 'type' => 'money', 'rules' => 'nullable|numeric|min:0', 'only' => 'hr:manage'],
                    'status' => ['label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Active', 'left' => 'Left'], 'rules' => 'required'],
                    'user_id' => ['label' => 'Login account', 'type' => 'select', 'options' => fn () => User::orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:users,id|unique:employees,user_id,{id}', 'hint' => 'Link to let this person sign in and use self-service.'],
                ],
            ],

            'leave' => [
                'title' => 'Leave requests', 'singular' => 'Leave request', 'group' => 'HR', 'icon' => 'calendar',
                'model' => LeaveRequest::class, 'area' => 'approve_leave', 'with' => ['employee', 'decider'],
                'guard' => fn ($u) => Access::can($u, 'approve_leave') || $u->employee ? null
                    : 'Your sign-in is not linked to an employee record yet. Ask HR to link it.',
                'order' => ['from_date', 'desc'], 'search' => ['reason', 'employee.name'],
                'self' => [
                    'create' => true,
                    'scope' => fn ($q, $u) => $q->whereHas('employee', fn ($e) => $e->where('user_id', $u->id)),
                    'own' => fn ($row, $u) => $row->status === 'pending' && $row->employee?->user_id === $u->id,
                ],
                'filters' => [
                    'status' => ['label' => 'Status', 'options' => ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected']],
                    'type' => ['label' => 'Type', 'options' => LeaveRequest::TYPES],
                ],
                'columns' => [['employee.name', 'Employee', 'link'], ['type', 'Type', 'option'], ['from_date', 'From', 'date'],
                    ['to_date', 'To', 'date'], ['days', 'Days'], ['status', 'Status', 'badge']],
                'fields' => [
                    'employee_id' => ['label' => 'Employee', 'type' => 'select', 'only' => 'approve_leave', 'options' => fn () => Employee::active()->orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'required|exists:employees,id'],
                    'type' => ['label' => 'Leave type', 'type' => 'select', 'options' => LeaveRequest::TYPES, 'rules' => 'required'],
                    'from_date' => ['label' => 'From', 'type' => 'date', 'rules' => 'required|date'],
                    'to_date' => ['label' => 'To', 'type' => 'date', 'rules' => 'required|date|after_or_equal:from_date'],
                    'reason' => ['label' => 'Reason', 'type' => 'textarea', 'rules' => 'nullable|string|max:500'],
                ],
                'defaults' => fn ($u) => Access::can($u, 'approve_leave') ? ['status' => 'pending'] : ['employee_id' => $u->employee?->id, 'status' => 'pending'],
                'saving' => function (array $d) {
                    if (isset($d['from_date'], $d['to_date'])) {
                        $d['days'] = self::workingDays($d['from_date'], $d['to_date']);
                    }

                    return $d;
                },
                'actions' => [
                    'approve' => ['label' => 'Approve', 'tone' => 'ok',
                        'can' => fn ($r, $u) => $r->status === 'pending' && Access::can($u, 'approve_leave', 'manage'),
                        'run' => function ($r, $u) {
                            $r->update(['status' => 'approved', 'decided_by' => $u->id, 'decided_at' => now()]);
                            foreach (CarbonPeriod::create($r->from_date, $r->to_date) as $day) {
                                if (! $day->isSunday()) {
                                    Attendance::updateOrCreate(['employee_id' => $r->employee_id, 'date' => $day->toDateString()],
                                        ['status' => 'leave', 'note' => 'Approved leave #'.$r->id]);
                                }
                            }

                            return 'Leave approved and marked in attendance.';
                        }],
                    'reject' => ['label' => 'Reject', 'tone' => 'bad',
                        'can' => fn ($r, $u) => $r->status === 'pending' && Access::can($u, 'approve_leave', 'manage'),
                        'run' => fn ($r, $u) => tap('Leave rejected.', fn () => $r->update(['status' => 'rejected', 'decided_by' => $u->id, 'decided_at' => now()]))],
                ],
            ],

            'departments' => [
                'title' => 'Departments', 'singular' => 'Department', 'group' => 'Setup', 'icon' => 'building',
                'model' => Department::class, 'area' => 'setup', 'order' => ['name', 'asc'], 'search' => ['name'],
                'columns' => [['name', 'Department', 'link']],
                'fields' => ['name' => ['label' => 'Name', 'rules' => 'required|string|max:80|unique:departments,name,{id}']],
            ],

            // ─────────────────────────── Finance ──────────────────────────
            'expenses' => [
                'title' => 'Expense claims', 'singular' => 'Expense claim', 'group' => 'Finance', 'icon' => 'receipt',
                'model' => Expense::class, 'area' => 'approve_expense', 'with' => ['department', 'submitter'],
                'order' => ['date', 'desc'], 'search' => ['description', 'submitter.name'],
                'self' => [
                    'create' => true,
                    'scope' => fn ($q, $u) => $q->where('submitted_by', $u->id),
                    'own' => fn ($row, $u) => $row->status === 'pending' && $row->submitted_by === $u->id,
                ],
                'filters' => [
                    'status' => ['label' => 'Status', 'options' => ['pending' => 'Pending', 'approved' => 'Approved', 'paid' => 'Paid', 'rejected' => 'Rejected']],
                    'category' => ['label' => 'Category', 'options' => Expense::CATEGORIES],
                    'month' => ['label' => 'Month', 'options' => fn () => self::recentMonths(), 'apply' => fn ($q, $v) => $q->whereBetween('date', [Carbon::parse($v.'-01')->startOfMonth(), Carbon::parse($v.'-01')->endOfMonth()])],
                ],
                'columns' => [['date', 'Date', 'date'], ['description', 'Description', 'link'], ['category', 'Category', 'option'],
                    ['submitter.name', 'By'], ['amount', 'Amount', 'money'], ['status', 'Status', 'badge']],
                'fields' => [
                    'date' => ['label' => 'Date', 'type' => 'date', 'rules' => 'required|date|before_or_equal:today'],
                    'category' => ['label' => 'Category', 'type' => 'select', 'options' => Expense::CATEGORIES, 'rules' => 'required'],
                    'description' => ['label' => 'Description', 'rules' => 'required|string|max:300'],
                    'amount' => ['label' => 'Amount (₹)', 'type' => 'money', 'rules' => 'required|numeric|min:1|max:10000000'],
                    'department_id' => ['label' => 'Department', 'type' => 'select', 'options' => fn () => Department::orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:departments,id'],
                ],
                'defaults' => fn ($u) => ['submitted_by' => $u->id, 'status' => 'pending'],
                'actions' => [
                    'approve' => ['label' => 'Approve', 'tone' => 'ok',
                        'can' => fn ($r, $u) => $r->status === 'pending' && $r->submitted_by !== $u->id && Access::can($u, 'approve_expense', 'manage'),
                        'run' => fn ($r, $u) => tap('Claim approved.', fn () => $r->update(['status' => 'approved', 'decided_by' => $u->id]))],
                    'reject' => ['label' => 'Reject', 'tone' => 'bad',
                        'can' => fn ($r, $u) => $r->status === 'pending' && $r->submitted_by !== $u->id && Access::can($u, 'approve_expense', 'manage'),
                        'run' => fn ($r, $u) => tap('Claim rejected.', fn () => $r->update(['status' => 'rejected', 'decided_by' => $u->id]))],
                    'pay' => ['label' => 'Mark paid', 'tone' => 'ok',
                        'can' => fn ($r, $u) => $r->status === 'approved' && Access::can($u, 'pay', 'manage'),
                        'run' => fn ($r, $u) => tap('Claim marked paid.', fn () => $r->update(['status' => 'paid', 'paid_on' => today()]))],
                ],
            ],

            'bills' => [
                'title' => 'Bills & payments', 'singular' => 'Bill', 'group' => 'Finance', 'icon' => 'wallet',
                'model' => Bill::class, 'area' => 'finance', 'with' => ['vendor'],
                'order' => ['due_date', 'asc'], 'search' => ['party', 'ref_no', 'note'],
                'filters' => [
                    'kind' => ['label' => 'Type', 'options' => ['payable' => 'Payable (we pay)', 'receivable' => 'Receivable (we get)']],
                    'state' => ['label' => 'State', 'options' => ['open' => 'Unpaid', 'overdue' => 'Overdue', 'due7' => 'Due in 7 days', 'settled' => 'Settled'],
                        'apply' => fn ($q, $v) => match ($v) {
                            'open' => $q->whereNull('paid_on'),
                            'overdue' => $q->whereNull('paid_on')->whereDate('due_date', '<', today()),
                            'due7' => $q->whereNull('paid_on')->whereBetween('due_date', [today(), today()->addDays(7)]),
                            'settled' => $q->whereNotNull('paid_on'),
                            default => $q,
                        }],
                ],
                'default_filters' => ['state' => 'open'],
                'columns' => [['kind', 'Type', 'option'], ['party', 'Party', 'link'], ['ref_no', 'Ref no.'], ['due_date', 'Due', 'date'],
                    ['amount', 'Amount', 'money'], ['state', 'State', 'badge']],
                'fields' => [
                    'kind' => ['label' => 'Type', 'type' => 'select', 'options' => ['payable' => 'Payable (we pay)', 'receivable' => 'Receivable (we get)'], 'rules' => 'required'],
                    'vendor_id' => ['label' => 'Vendor', 'type' => 'select', 'options' => fn () => Vendor::orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:vendors,id', 'hint' => 'Optional. Party name is filled from the vendor if left blank.'],
                    'party' => ['label' => 'Party name', 'rules' => 'required_without:vendor_id|nullable|string|max:150'],
                    'ref_no' => ['label' => 'Invoice / ref no.', 'rules' => 'nullable|string|max:40'],
                    'bill_date' => ['label' => 'Bill date', 'type' => 'date', 'rules' => 'required|date'],
                    'due_date' => ['label' => 'Due date', 'type' => 'date', 'rules' => 'required|date|after_or_equal:bill_date'],
                    'amount' => ['label' => 'Amount (₹)', 'type' => 'money', 'rules' => 'required|numeric|min:1'],
                    'note' => ['label' => 'Note', 'type' => 'textarea', 'rules' => 'nullable|string|max:300'],
                ],
                'saving' => function (array $d) {
                    if (empty($d['party']) && ! empty($d['vendor_id'])) {
                        $d['party'] = Vendor::find($d['vendor_id'])?->name;
                    }

                    return $d;
                },
                'actions' => [
                    'settle' => ['label' => 'Mark paid / received', 'tone' => 'ok',
                        'can' => fn ($r, $u) => ! $r->paid_on && Access::can($u, 'finance', 'manage'),
                        'run' => fn ($r) => tap('Marked settled.', fn () => $r->update(['paid_on' => today()]))],
                ],
            ],

            // ──────────────────────────── Admin ───────────────────────────
            'tasks' => [
                'title' => 'Tasks', 'singular' => 'Task', 'group' => 'Admin', 'icon' => 'check',
                'model' => Task::class, 'area' => 'tasks_all', 'with' => ['assignee', 'creator'],
                'order' => ['due_date', 'asc'], 'search' => ['title', 'details'],
                'self' => [
                    'create' => true,
                    'scope' => fn ($q, $u) => $q->where(fn ($w) => $w->where('assigned_to', $u->id)->orWhere('created_by', $u->id)),
                    'own' => fn ($row, $u) => $row->created_by === $u->id,
                ],
                'filters' => [
                    'state' => ['label' => 'State', 'options' => ['open' => 'Open', 'overdue' => 'Overdue', 'today' => 'Due today', 'done' => 'Done', 'mine' => 'Assigned to me'],
                        'apply' => fn ($q, $v) => match ($v) {
                            'open' => $q->whereNull('done_at'),
                            'overdue' => $q->whereNull('done_at')->whereDate('due_date', '<', today()),
                            'today' => $q->whereNull('done_at')->whereDate('due_date', today()),
                            'done' => $q->whereNotNull('done_at'),
                            'mine' => $q->where('assigned_to', auth()->id()),
                            default => $q,
                        }],
                    'area' => ['label' => 'Area', 'options' => Task::AREAS],
                ],
                'default_filters' => ['state' => 'open'],
                'columns' => [['title', 'Task', 'link'], ['area', 'Area', 'option'], ['assignee.name', 'Assigned to'],
                    ['due_date', 'Due', 'date'], ['priority', 'Priority', 'badge'], ['task_state', 'State', 'badge']],
                'fields' => [
                    'title' => ['label' => 'Task', 'rules' => 'required|string|max:200'],
                    'details' => ['label' => 'Details', 'type' => 'textarea', 'rules' => 'nullable|string|max:2000'],
                    'area' => ['label' => 'Area', 'type' => 'select', 'options' => Task::AREAS, 'rules' => 'required'],
                    'priority' => ['label' => 'Priority', 'type' => 'select', 'options' => Task::PRIORITIES, 'rules' => 'required'],
                    'assigned_to' => ['label' => 'Assign to', 'type' => 'select', 'only' => 'assign', 'options' => fn () => User::where('active', true)->orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:users,id'],
                    'due_date' => ['label' => 'Due date', 'type' => 'date', 'rules' => 'nullable|date'],
                ],
                'defaults' => fn ($u) => ['created_by' => $u->id] + (Access::can($u, 'assign') ? [] : ['assigned_to' => $u->id]),
                'actions' => [
                    'done' => ['label' => 'Mark done', 'tone' => 'ok',
                        'can' => fn ($r, $u) => ! $r->done_at && ($r->assigned_to === $u->id || $r->created_by === $u->id || Access::can($u, 'tasks_all', 'manage')),
                        'run' => fn ($r) => tap('Task done. 👍', fn () => $r->update(['done_at' => now()]))],
                    'reopen' => ['label' => 'Reopen', 'tone' => 'plain',
                        'can' => fn ($r, $u) => (bool) $r->done_at && ($r->created_by === $u->id || Access::can($u, 'tasks_all', 'manage')),
                        'run' => fn ($r) => tap('Task reopened.', fn () => $r->update(['done_at' => null]))],
                ],
            ],

            'assets' => [
                'title' => 'Assets', 'singular' => 'Asset', 'group' => 'Admin', 'icon' => 'box',
                'model' => Asset::class, 'area' => 'office', 'with' => ['employee'],
                'order' => ['tag', 'asc'], 'search' => ['tag', 'name', 'location', 'employee.name'],
                'filters' => [
                    'status' => ['label' => 'Status', 'options' => Asset::STATUSES],
                    'category' => ['label' => 'Category', 'options' => Asset::CATEGORIES],
                    'warranty' => ['label' => 'Warranty', 'options' => ['30' => 'Ends in 30 days', 'expired' => 'Expired'],
                        'apply' => fn ($q, $v) => $v === 'expired' ? $q->whereDate('warranty_until', '<', today())
                            : $q->whereBetween('warranty_until', [today(), today()->addDays(30)])],
                ],
                'columns' => [['tag', 'Tag'], ['name', 'Asset', 'link'], ['category', 'Category', 'option'], ['employee.name', 'With'],
                    ['location', 'Location'], ['warranty_until', 'Warranty', 'date'], ['status', 'Status', 'badge']],
                'fields' => [
                    'tag' => ['label' => 'Asset tag', 'rules' => 'required|string|max:30|unique:assets,tag,{id}'],
                    'name' => ['label' => 'Description', 'rules' => 'required|string|max:150'],
                    'category' => ['label' => 'Category', 'type' => 'select', 'options' => Asset::CATEGORIES, 'rules' => 'required'],
                    'employee_id' => ['label' => 'Issued to', 'type' => 'select', 'options' => fn () => Employee::active()->orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:employees,id'],
                    'location' => ['label' => 'Location', 'rules' => 'nullable|string|max:80'],
                    'purchase_date' => ['label' => 'Purchase date', 'type' => 'date', 'rules' => 'nullable|date'],
                    'cost' => ['label' => 'Cost (₹)', 'type' => 'money', 'rules' => 'nullable|numeric|min:0'],
                    'warranty_until' => ['label' => 'Warranty until', 'type' => 'date', 'rules' => 'nullable|date'],
                    'status' => ['label' => 'Status', 'type' => 'select', 'options' => Asset::STATUSES, 'rules' => 'required'],
                ],
            ],

            'vendors' => [
                'title' => 'Vendors', 'singular' => 'Vendor', 'group' => 'Admin', 'icon' => 'truck',
                'model' => Vendor::class, 'area' => 'office', 'manage_area' => ['office', 'finance'],
                'order' => ['name', 'asc'], 'search' => ['name', 'contact_person', 'phone', 'gstin', 'category'],
                'columns' => [['name', 'Vendor', 'link'], ['category', 'Supplies'], ['contact_person', 'Contact'], ['phone', 'Phone'], ['gstin', 'GSTIN']],
                'fields' => [
                    'name' => ['label' => 'Vendor name', 'rules' => 'required|string|max:150|unique:vendors,name,{id}'],
                    'category' => ['label' => 'What they supply', 'rules' => 'nullable|string|max:40'],
                    'contact_person' => ['label' => 'Contact person', 'rules' => 'nullable|string|max:100'],
                    'phone' => ['label' => 'Phone', 'rules' => 'nullable|string|max:20'],
                    'email' => ['label' => 'Email', 'type' => 'email', 'rules' => 'nullable|email|max:150'],
                    'gstin' => ['label' => 'GSTIN', 'rules' => ['nullable', 'string', 'size:15', 'regex:/^[0-9A-Z]{15}$/']],
                ],
            ],

            'notices' => [
                'title' => 'Notices', 'singular' => 'Notice', 'group' => 'Admin', 'icon' => 'megaphone',
                'model' => Notice::class, 'area' => 'notices', 'with' => ['poster'],
                'order' => ['created_at', 'desc'], 'search' => ['title', 'body'],
                'columns' => [['title', 'Notice', 'link'], ['poster.name', 'Posted by'], ['created_at', 'Posted', 'date'], ['show_until', 'Show until', 'date']],
                'fields' => [
                    'title' => ['label' => 'Title', 'rules' => 'required|string|max:150'],
                    'body' => ['label' => 'Message', 'type' => 'textarea', 'rules' => 'required|string|max:3000'],
                    'show_until' => ['label' => 'Show on dashboard until', 'type' => 'date', 'rules' => 'nullable|date', 'hint' => 'Leave blank to keep showing.'],
                ],
                'defaults' => fn ($u) => ['posted_by' => $u->id],
            ],

            'users' => [
                'title' => 'Users & roles', 'singular' => 'User', 'group' => 'Setup', 'icon' => 'key',
                'model' => User::class, 'area' => 'users', 'order' => ['name', 'asc'], 'search' => ['name', 'email'],
                'filters' => ['role' => ['label' => 'Role', 'options' => User::ROLES]],
                'columns' => [['name', 'Name', 'link'], ['email', 'Email'], ['role', 'Role', 'option'], ['active', 'Active', 'bool']],
                'fields' => [
                    'name' => ['label' => 'Name', 'rules' => 'required|string|max:120'],
                    'email' => ['label' => 'Email (sign-in)', 'type' => 'email', 'rules' => 'required|email|max:150|unique:users,email,{id}'],
                    'phone' => ['label' => 'Mobile', 'rules' => 'nullable|string|max:20'],
                    'role' => ['label' => 'Role', 'type' => 'select', 'options' => User::ROLES, 'rules' => 'required'],
                    'active' => ['label' => 'Can sign in', 'type' => 'select', 'options' => ['1' => 'Yes', '0' => 'No (disabled)'], 'rules' => 'required|boolean'],
                    'password' => ['label' => 'Password', 'type' => 'password', 'rules' => 'nullable|string|min:8|max:100', 'create_rules' => 'required|string|min:8|max:100', 'hint' => 'At least 8 characters. Leave blank to keep the current one.'],
                ],
            ],
        ];
    }

    public static function get(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }

    /** Mon–Sat working days between two dates (Sunday off). */
    public static function workingDays($from, $to): float
    {
        $n = 0;
        foreach (CarbonPeriod::create(Carbon::parse($from), Carbon::parse($to)) as $d) {
            $n += $d->isSunday() ? 0 : 1;
        }

        return (float) max($n, 0.5);
    }

    public static function recentMonths(int $n = 12): array
    {
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $m = today()->startOfMonth()->subMonths($i);
            $out[$m->format('Y-m')] = $m->format('M Y');
        }

        return $out;
    }
}
