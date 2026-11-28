<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

// First sign-in on a new server:  php artisan hub:admin "Your Name" you@company.com
Artisan::command('hub:admin {name} {email}', function (string $name, string $email) {
    $password = Str::password(14, symbols: false);
    $u = User::updateOrCreate(['email' => $email], ['name' => $name, 'role' => 'admin', 'active' => true, 'password' => $password]);
    $this->info("Admin ready: {$u->email}");
    $this->line("Temporary password: {$password}");
    $this->line('Sign in and change it under My account.');
})->purpose('Create or reset an admin login');
