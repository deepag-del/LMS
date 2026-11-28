<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Office Hub domain tables: shared (departments, notices, tasks),
 * HR (employees, attendance, leave), Finance (expenses, bills),
 * Admin (vendors, assets).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->unique();
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 120);
            $t->string('email', 150)->nullable()->unique();
            $t->string('phone', 20)->nullable();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('designation', 80)->nullable();
            $t->date('date_joined')->nullable();
            $t->decimal('monthly_ctc', 12, 2)->default(0);
            $t->string('status', 12)->default('active')->index(); // active | left
            $t->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('date')->index();
            $t->string('status', 12); // present | absent | half_day | leave | wfh
            $t->time('check_in')->nullable();
            $t->time('check_out')->nullable();
            $t->string('note', 200)->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'date']);
        });

        Schema::create('leave_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('type', 12); // casual | sick | earned | unpaid
            $t->date('from_date');
            $t->date('to_date');
            $t->decimal('days', 5, 1);
            $t->string('reason', 500)->nullable();
            $t->string('status', 12)->default('pending')->index(); // pending | approved | rejected
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->date('date')->index();
            $t->string('category', 30)->index();
            $t->string('description', 300);
            $t->decimal('amount', 12, 2);
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 12)->default('pending')->index(); // pending | approved | rejected | paid
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->date('paid_on')->nullable();
            $t->timestamps();
        });

        Schema::create('vendors', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150)->unique();
            $t->string('category', 40)->nullable();
            $t->string('contact_person', 100)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('email', 150)->nullable();
            $t->string('gstin', 15)->nullable();
            $t->timestamps();
        });

        Schema::create('bills', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 12)->index(); // payable | receivable
            $t->string('party', 150);
            $t->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $t->string('ref_no', 40)->nullable();
            $t->date('bill_date');
            $t->date('due_date')->index();
            $t->decimal('amount', 12, 2);
            $t->date('paid_on')->nullable()->index();
            $t->string('note', 300)->nullable();
            $t->timestamps();
        });

        Schema::create('assets', function (Blueprint $t) {
            $t->id();
            $t->string('tag', 30)->unique();
            $t->string('name', 150);
            $t->string('category', 30);
            $t->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $t->string('location', 80)->nullable();
            $t->date('purchase_date')->nullable();
            $t->decimal('cost', 12, 2)->default(0);
            $t->date('warranty_until')->nullable();
            $t->string('status', 12)->default('in_use')->index(); // in_use | spare | repair | retired
            $t->timestamps();
        });

        Schema::create('tasks', function (Blueprint $t) {
            $t->id();
            $t->string('title', 200);
            $t->text('details')->nullable();
            $t->string('area', 10)->default('admin')->index(); // admin | hr | finance
            $t->string('priority', 8)->default('normal'); // low | normal | high
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->date('due_date')->nullable()->index();
            $t->timestamp('done_at')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('notices', function (Blueprint $t) {
            $t->id();
            $t->string('title', 150);
            $t->text('body');
            $t->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->date('show_until')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['notices', 'tasks', 'assets', 'bills', 'vendors', 'expenses',
            'leave_requests', 'attendances', 'employees', 'departments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
