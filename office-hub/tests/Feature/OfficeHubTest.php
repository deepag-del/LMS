<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\LeaveRequest;
use App\Models\Task;
use App\Models\User;
use App\Support\Format;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfficeHubTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function as(string $role): User
    {
        $u = User::where('email', $role.'@example.com')->firstOrFail();
        $this->actingAs($u);

        return $u;
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }

    public function test_login_and_disabled_user_blocked(): void
    {
        $this->post('/login', ['email' => 'staff@example.com', 'password' => 'password'])->assertRedirect('/');
        auth()->logout();
        User::where('email', 'staff@example.com')->update(['active' => false]);
        $this->post('/login', ['email' => 'staff@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
    }

    public function test_every_role_sees_its_dashboard(): void
    {
        foreach (['admin', 'manager', 'hr', 'finance', 'office', 'staff'] as $role) {
            $this->as($role);
            $this->get('/')->assertOk()->assertSee('Today');
        }
    }

    public function test_permission_matrix(): void
    {
        $expect = [
            'staff' => ['/m/employees' => 403, '/m/bills' => 403, '/m/users' => 403, '/m/expenses' => 200, '/m/leave' => 200, '/m/tasks' => 200],
            'finance' => ['/m/bills' => 200, '/m/employees' => 403, '/attendance/report' => 403],
            'hr' => ['/m/employees' => 200, '/attendance/report' => 200, '/m/bills' => 403, '/m/users' => 403],
            'manager' => ['/m/bills' => 200, '/m/employees' => 200, '/m/users' => 403],
            'admin' => ['/m/users' => 200, '/m/departments' => 200],
        ];
        foreach ($expect as $role => $paths) {
            $this->as($role);
            foreach ($paths as $path => $code) {
                $this->get($path)->assertStatus($code);
            }
        }
    }

    public function test_staff_only_sees_own_claims(): void
    {
        $u = $this->as('staff');
        $other = Expense::where('submitted_by', '!=', $u->id)->first();
        $this->get('/m/expenses/'.$other->id)->assertNotFound();
        $this->get('/m/expenses')->assertOk()->assertDontSee(e($other->description.'xx'));
    }

    public function test_salary_hidden_from_non_hr(): void
    {
        $this->as('manager');
        $this->get('/m/employees/1')->assertOk()->assertDontSee('Monthly CTC');
        $this->as('hr');
        $this->get('/m/employees/1')->assertOk()->assertSee('Monthly CTC');
    }

    public function test_leave_request_and_approval_marks_attendance(): void
    {
        $staff = $this->as('staff');
        $monday = today()->next('Monday');
        $this->post('/m/leave', ['type' => 'casual', 'from_date' => $monday->toDateString(), 'to_date' => $monday->copy()->addDays(1)->toDateString(), 'reason' => 'Test'])
            ->assertRedirect();
        $leave = LeaveRequest::latest('id')->first();
        $this->assertSame($staff->employee->id, $leave->employee_id);
        $this->assertSame('pending', $leave->status);
        $this->assertEquals(2.0, (float) $leave->days);

        // staff cannot approve own leave
        $this->post("/m/leave/{$leave->id}/act/approve")->assertForbidden();

        $this->as('hr');
        $this->post("/m/leave/{$leave->id}/act/approve")->assertRedirect();
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame('leave', Attendance::where('employee_id', $staff->employee->id)->whereDate('date', $monday)->value('status'));
    }

    public function test_expense_claim_flow_and_no_self_approval(): void
    {
        $this->as('finance');
        $this->post('/m/expenses', ['date' => today()->toDateString(), 'category' => 'travel', 'description' => 'Taxi', 'amount' => 450])->assertRedirect();
        $own = Expense::latest('id')->first();
        $this->post("/m/expenses/{$own->id}/act/approve")->assertForbidden();

        $this->as('staff');
        $this->post('/m/expenses', ['date' => today()->toDateString(), 'category' => 'travel', 'description' => 'Bus', 'amount' => 120, 'status' => 'paid'])->assertRedirect();
        $claim = Expense::latest('id')->first();
        $this->assertSame('pending', $claim->status, 'status cannot be set by the submitter');

        $this->as('manager');
        $this->post("/m/expenses/{$claim->id}/act/approve");
        $this->post("/m/expenses/{$claim->id}/act/pay")->assertForbidden(); // only finance pays
        $this->as('finance');
        $this->post("/m/expenses/{$claim->id}/act/pay");
        $this->assertSame('paid', $claim->fresh()->status);
    }

    public function test_validation_errors_are_shown(): void
    {
        $this->as('staff');
        $this->post('/m/expenses', ['date' => today()->addDay()->toDateString(), 'category' => 'nope', 'amount' => -5])
            ->assertSessionHasErrors(['date', 'category', 'description', 'amount']);
    }

    public function test_check_in_and_out(): void
    {
        $u = $this->as('staff');
        $this->post('/attendance/check-in')->assertSessionHas('ok');
        $this->post('/attendance/check-in')->assertSessionHas('error');
        $this->post('/attendance/check-out')->assertSessionHas('ok');
        $row = Attendance::where('employee_id', $u->employee->id)->whereDate('date', today())->first();
        $this->assertSame('present', $row->status);
        $this->assertNotNull($row->check_out);
    }

    public function test_hr_attendance_register_save(): void
    {
        $this->as('hr');
        $e = Employee::active()->first();
        $this->post('/attendance', ['date' => today()->toDateString(), 'status' => [$e->id => 'wfh']])->assertSessionHas('ok');
        $this->assertSame('wfh', Attendance::where('employee_id', $e->id)->whereDate('date', today())->value('status'));
        $this->as('staff');
        $this->post('/attendance', ['date' => today()->toDateString(), 'status' => [$e->id => 'absent']])->assertForbidden();
    }

    public function test_tasks_done_and_staff_scope(): void
    {
        $u = $this->as('staff');
        $mine = Task::where('assigned_to', $u->id)->whereNull('done_at')->first();
        $notMine = Task::where('assigned_to', '!=', $u->id)->where('created_by', '!=', $u->id)->first();
        $this->get("/m/tasks/{$notMine->id}")->assertNotFound();
        $this->post("/m/tasks/{$mine->id}/act/done")->assertRedirect();
        $this->assertNotNull($mine->fresh()->done_at);
        // staff tasks are always assigned to themselves
        $this->post('/m/tasks', ['title' => 'Mine', 'area' => 'admin', 'priority' => 'normal', 'assigned_to' => 1]);
        $this->assertSame($u->id, Task::latest('id')->first()->assigned_to);
    }

    public function test_admin_cannot_lock_self_out(): void
    {
        $u = $this->as('admin');
        $this->put("/m/users/{$u->id}", ['name' => $u->name, 'email' => $u->email, 'role' => 'staff', 'active' => '1'])->assertSessionHas('error');
        $this->assertSame('admin', $u->fresh()->role);
    }

    public function test_csv_export_neutralises_formulas(): void
    {
        $this->as('finance');
        $this->post('/m/expenses', ['date' => today()->toDateString(), 'category' => 'other', 'description' => '=HYPERLINK("x")', 'amount' => 10]);
        $csv = $this->get('/m/expenses?export=csv&q=HYPERLINK')->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_api_login_dashboard_and_claim(): void
    {
        $token = $this->postJson('/api/login', ['email' => 'staff@example.com', 'password' => 'password', 'device' => 'test'])
            ->assertOk()->json('token');
        $h = ['Authorization' => 'Bearer '.$token];
        $this->getJson('/api/me', $h)->assertOk()->assertJsonPath('role', 'staff');
        $this->getJson('/api/dashboard', $h)->assertOk()->assertJsonStructure(['me' => ['open_tasks'], 'tasks', 'notices'])->assertJsonMissing(['finance']);
        $this->getJson('/api/m/bills', $h)->assertForbidden();
        $this->postJson('/api/m/expenses', ['date' => today()->toDateString(), 'category' => 'food', 'description' => 'Tea', 'amount' => 80], $h)
            ->assertCreated()->assertJsonPath('fields.amount', '80.00');
        $this->postJson('/api/attendance/check-in', [], $h)->assertOk();
        $this->postJson('/api/login', ['email' => 'staff@example.com', 'password' => 'wrong'])->assertStatus(422);
    }

    public function test_indian_money_format(): void
    {
        $this->assertSame('₹12,34,567', Format::inr(1234567));
        $this->assertSame('₹999', Format::inr(999));
        $this->assertSame('₹1.2L', Format::inrShort(123456));
        $this->assertSame('₹2.5Cr', Format::inrShort(25000000));
    }
}
