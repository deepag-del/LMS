<?php

namespace Database\Seeders;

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
use App\Support\Resources;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Fake but realistic data for trying the app. Every demo login uses password "password". */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(42);
        $today = today();
        $pw = Hash::make('password');

        $depts = collect(['Administration', 'Finance & Accounts', 'Human Resources', 'R&D Lab', 'Quality Assurance', 'Stores & Purchase', 'IT'])
            ->mapWithKeys(fn ($n) => [$n => Department::create(['name' => $n])->id]);

        $logins = [
            ['Asha Mehta', 'admin@example.com', 'admin', 'Administration', 'COO'],
            ['Rohit Verma', 'manager@example.com', 'manager', 'R&D Lab', 'Lab Head'],
            ['Neha Kapoor', 'hr@example.com', 'hr', 'Human Resources', 'HR Executive'],
            ['Vikram Singh', 'finance@example.com', 'finance', 'Finance & Accounts', 'Accounts Manager'],
            ['Pooja Nair', 'office@example.com', 'office', 'Administration', 'Admin Executive'],
            ['Arjun Das', 'staff@example.com', 'staff', 'R&D Lab', 'Research Associate'],
        ];
        $users = [];
        $n = 1;
        foreach ($logins as [$name, $email, $role, $dept, $title]) {
            $u = User::create(['name' => $name, 'email' => $email, 'password' => $pw, 'role' => $role, 'active' => true]);
            $users[$role] = $u;
            Employee::create(['code' => sprintf('E%03d', $n++), 'name' => $name, 'email' => $email, 'phone' => '98'.mt_rand(10000000, 99999999),
                'department_id' => $depts[$dept], 'designation' => $title, 'date_joined' => $today->copy()->subDays(mt_rand(200, 2500)),
                'monthly_ctc' => mt_rand(40, 250) * 1000, 'status' => 'active', 'user_id' => $u->id]);
        }

        $first = ['Amit', 'Sunita', 'Rahul', 'Kavita', 'Sanjay', 'Priya', 'Manoj', 'Deepika', 'Anil', 'Ritu', 'Suresh', 'Meena', 'Karan', 'Anjali',
            'Ravi', 'Swati', 'Gaurav', 'Nisha', 'Ajay', 'Shweta', 'Vivek', 'Komal', 'Harish', 'Tanvi'];
        $last = ['Sharma', 'Gupta', 'Patel', 'Yadav', 'Joshi', 'Reddy', 'Iyer', 'Malhotra', 'Chauhan', 'Bansal', 'Pandey', 'Mishra'];
        $titles = ['Analyst', 'Chemist', 'Executive', 'Officer', 'Assistant', 'Technician', 'Associate'];
        foreach ($first as $i => $f) {
            $name = $f.' '.$last[$i % count($last)];
            Employee::create(['code' => sprintf('E%03d', $n++), 'name' => $name, 'email' => strtolower($f.'.'.$last[$i % count($last)]).'@example.com',
                'phone' => '9'.mt_rand(100000000, 999999999), 'department_id' => $depts->values()[$i % $depts->count()],
                'designation' => $titles[$i % count($titles)], 'date_joined' => $i < 2 ? $today->copy()->startOfMonth()->addDays($i) : $today->copy()->subDays(mt_rand(60, 3000)),
                'monthly_ctc' => mt_rand(22, 90) * 1000, 'status' => $i === 23 ? 'left' : 'active']);
        }

        // Attendance: last 30 days (not Sundays); today only partly marked.
        $emps = Employee::active()->get();
        for ($i = 30; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i);
            if ($d->isSunday()) {
                continue;
            }
            foreach ($emps as $e) {
                if ($e->date_joined && $e->date_joined->gt($d)) {
                    continue;
                }
                if ($i === 0 && mt_rand(1, 100) > 70) {
                    continue;
                }
                $r = mt_rand(1, 100);
                $status = $r <= 84 ? 'present' : ($r <= 89 ? 'wfh' : ($r <= 92 ? 'half_day' : ($r <= 97 ? 'leave' : 'absent')));
                $in = in_array($status, ['present', 'half_day']) ? sprintf('%02d:%02d:00', mt_rand(8, 9), mt_rand(0, 59)) : null;
                Attendance::create(['employee_id' => $e->id, 'date' => $d->toDateString(), 'status' => $status, 'check_in' => $in,
                    'check_out' => $in && $i > 0 ? sprintf('%02d:%02d:00', $status === 'half_day' ? 13 : mt_rand(17, 19), mt_rand(0, 59)) : null]);
            }
        }
        Attendance::where('employee_id', $users['staff']->employee->id)->whereDate('date', $today)->delete();

        // Leave
        foreach ([[7, 'casual', 3, 4, 'pending', 'Family function in Jaipur'], [9, 'sick', 0, 1, 'pending', 'Fever, doctor advised rest'],
            [12, 'earned', 10, 14, 'pending', 'Annual holiday'], [6, 'casual', -12, -12, 'approved', 'Personal work'],
            [14, 'sick', -6, -5, 'approved', 'Viral infection'], [16, 'unpaid', -20, -18, 'rejected', 'Travel']] as [$e, $type, $a, $b, $st, $why]) {
            $from = $today->copy()->addDays($a);
            $to = $today->copy()->addDays($b);
            LeaveRequest::create(['employee_id' => $e, 'type' => $type, 'from_date' => $from, 'to_date' => $to, 'days' => Resources::workingDays($from, $to),
                'reason' => $why, 'status' => $st, 'decided_by' => $st === 'pending' ? null : $users['hr']->id, 'decided_at' => $st === 'pending' ? null : now()]);
        }
        LeaveRequest::create(['employee_id' => $users['staff']->employee->id, 'type' => 'casual', 'from_date' => $today->copy()->addDays(8),
            'to_date' => $today->copy()->addDays(8), 'days' => 1, 'reason' => 'Bank work', 'status' => 'pending']);

        // Expenses: 6 months
        $cats = ['travel' => [800, 9000], 'office' => [300, 4000], 'utilities' => [4000, 22000], 'maintenance' => [1500, 18000],
            'it' => [1000, 30000], 'food' => [500, 3500], 'courier' => [150, 1200], 'other' => [200, 5000]];
        $desc = ['travel' => ['Cab to client site', 'Train fare – Delhi', 'Fuel reimbursement'], 'office' => ['Stationery', 'Printer cartridges', 'Files & folders'],
            'utilities' => ['Electricity bill', 'Internet – monthly', 'Water supply'], 'maintenance' => ['AC servicing', 'Plumbing repair', 'Fume hood service'],
            'it' => ['Software licence renewal', 'Keyboard & mouse', 'Cloud backup'], 'food' => ['Pantry supplies', 'Team lunch', 'Tea & coffee'],
            'courier' => ['Sample dispatch', 'Document courier'], 'other' => ['Misc purchase', 'Festival decoration']];
        $submitters = User::pluck('id')->all();
        for ($i = 0; $i < 140; $i++) {
            $cat = array_rand($cats);
            $d = $today->copy()->subDays(mt_rand(0, 175));
            $status = $d->diffInDays($today) > 20 ? (mt_rand(1, 10) > 1 ? 'paid' : 'rejected') : ['pending', 'pending', 'approved', 'paid'][mt_rand(0, 3)];
            Expense::create(['date' => $d, 'category' => $cat, 'description' => $desc[$cat][array_rand($desc[$cat])],
                'amount' => mt_rand($cats[$cat][0], $cats[$cat][1]), 'department_id' => $depts->random(), 'submitted_by' => $submitters[array_rand($submitters)],
                'status' => $status, 'decided_by' => $status === 'pending' ? null : $users['finance']->id, 'paid_on' => $status === 'paid' ? $d->copy()->addDays(5) : null]);
        }
        Expense::create(['date' => $today->copy()->subDays(2), 'category' => 'travel', 'description' => 'Auto fare – vendor visit', 'amount' => 640,
            'submitted_by' => $users['staff']->id, 'status' => 'pending', 'department_id' => $depts['R&D Lab']]);

        // Vendors & bills
        $vendors = collect([['Sigma Lab Supplies', 'Chemicals & reagents'], ['CoolAir Services', 'HVAC maintenance'], ['NetSpeed Broadband', 'Internet'],
            ['PrintPro Stationers', 'Stationery'], ['SafeGuard Security', 'Security services'], ['BlueDart Courier', 'Courier'], ['TechKart IT', 'IT hardware']])
            ->map(fn ($v, $i) => Vendor::create(['name' => $v[0], 'category' => $v[1], 'contact_person' => $first[$i].' '.$last[$i], 'phone' => '9'.mt_rand(100000000, 999999999),
                'gstin' => sprintf('07AAB%s%04d1Z%d', chr(65 + $i), mt_rand(1000, 9999), $i)]));
        foreach ($vendors as $i => $v) {
            foreach ([-40, -8, 3, 12] as $j => $offset) {
                $due = $today->copy()->addDays($offset + $i);
                Bill::create(['kind' => 'payable', 'party' => $v->name, 'vendor_id' => $v->id, 'ref_no' => 'INV-'.mt_rand(1000, 9999),
                    'bill_date' => $due->copy()->subDays(30), 'due_date' => $due, 'amount' => mt_rand(8, 180) * 500,
                    'paid_on' => $offset < -20 || ($offset < 0 && $i % 3) ? $due->copy()->subDays(1) : null]);
            }
        }
        foreach (['Apex Pharma Ltd', 'Zenith Healthcare', 'Medline Exports'] as $i => $c) {
            foreach ([-15, 10, 25] as $offset) {
                Bill::create(['kind' => 'receivable', 'party' => $c, 'ref_no' => 'SO-'.mt_rand(100, 999), 'bill_date' => $today->copy()->addDays($offset - 30),
                    'due_date' => $today->copy()->addDays($offset + $i), 'amount' => mt_rand(40, 400) * 1000, 'paid_on' => $offset < 0 && $i === 0 ? $today->copy()->subDays(3) : null]);
            }
        }

        // Assets
        $holders = Employee::active()->pluck('id')->all();
        $specs = [['laptop', 'Dell Latitude 5440', 65000], ['laptop', 'HP ProBook 450', 58000], ['desktop', 'Lenovo ThinkCentre', 42000],
            ['phone', 'Samsung Galaxy A35', 28000], ['printer', 'HP LaserJet Pro', 24000], ['equipment', 'Analytical balance', 185000],
            ['equipment', 'pH meter', 32000], ['furniture', 'Workstation desk', 14000], ['vehicle', 'Maruti Eeco (staff van)', 560000]];
        for ($i = 1; $i <= 32; $i++) {
            [$cat, $name, $cost] = $specs[$i % count($specs)];
            $bought = $today->copy()->subDays(mt_rand(30, 1400));
            Asset::create(['tag' => sprintf('AST-%04d', $i), 'name' => $name, 'category' => $cat,
                'employee_id' => in_array($cat, ['laptop', 'phone', 'desktop']) ? $holders[array_rand($holders)] : null,
                'location' => ['Lab 1', 'Lab 2', 'Office floor', 'Store room', 'Reception'][$i % 5], 'purchase_date' => $bought, 'cost' => $cost,
                'warranty_until' => $i % 7 === 0 ? $today->copy()->addDays(mt_rand(3, 28)) : $bought->copy()->addYears(3),
                'status' => $i % 11 === 0 ? 'repair' : ($i % 13 === 0 ? 'spare' : 'in_use')]);
        }

        // Tasks
        $tasks = [
            ['Pay electricity bill', 'finance', 'high', 'finance', 0], ['Process approved claims (weekly)', 'finance', 'normal', 'finance', 2],
            ['GST return – GSTR-3B', 'finance', 'high', 'finance', 5], ['Reconcile bank statement', 'finance', 'normal', 'finance', -2],
            ['Onboarding kit for new joiners', 'hr', 'normal', 'hr', 1], ['Publish holiday list for next year', 'hr', 'low', 'hr', 14],
            ['Collect pending PF forms', 'hr', 'high', 'hr', -1], ['Fire extinguisher refill check', 'admin', 'high', 'office', 0],
            ['Renew AMC for AC units', 'admin', 'normal', 'office', 6], ['Order pantry supplies', 'admin', 'low', 'office', 1],
            ['Review lab consumables stock', 'admin', 'normal', 'manager', 3], ['Calibrate pH meter', 'admin', 'normal', 'staff', 0],
            ['Submit monthly lab report', 'admin', 'high', 'staff', -1], ['Update visitor register', 'admin', 'low', 'office', null],
        ];
        foreach ($tasks as [$title, $area, $pri, $who, $due]) {
            Task::create(['title' => $title, 'area' => $area, 'priority' => $pri, 'assigned_to' => $users[$who]->id, 'created_by' => $users['admin']->id,
                'due_date' => $due === null ? null : $today->copy()->addDays($due)]);
        }
        Task::create(['title' => 'Vendor KYC update', 'area' => 'finance', 'priority' => 'normal', 'assigned_to' => $users['finance']->id,
            'created_by' => $users['admin']->id, 'due_date' => $today->copy()->subDays(4), 'done_at' => now()->subDays(3)]);

        Notice::create(['title' => 'Office closed on Monday', 'body' => 'The office will remain closed for the festival. Lab emergency contact: Rohit (manager).',
            'posted_by' => $users['hr']->id, 'show_until' => $today->copy()->addDays(5)]);
        Notice::create(['title' => 'Submit November claims by the 30th', 'body' => 'Please upload all expense claims for this month before the 30th so they are paid in this cycle.',
            'posted_by' => $users['finance']->id]);
    }
}
