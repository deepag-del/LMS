<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ResourceController as R;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/', DashboardController::class)->name('home');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/account', [AuthController::class, 'account'])->name('account');
    Route::post('/account/password', [AuthController::class, 'password'])->name('account.password');

    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance');
    Route::post('/attendance', [AttendanceController::class, 'save'])->name('attendance.save');
    Route::get('/attendance/report', [AttendanceController::class, 'report'])->name('attendance.report');
    Route::get('/attendance/me', [AttendanceController::class, 'mine'])->name('attendance.mine');
    Route::post('/attendance/check-{dir}', [AttendanceController::class, 'check'])->whereIn('dir', ['in', 'out'])->name('attendance.check');

    Route::get('/m/{slug}', [R::class, 'index'])->name('m.index');
    Route::get('/m/{slug}/new', [R::class, 'create'])->name('m.create');
    Route::post('/m/{slug}', [R::class, 'store'])->name('m.store');
    Route::get('/m/{slug}/{id}', [R::class, 'show'])->whereNumber('id')->name('m.show');
    Route::get('/m/{slug}/{id}/edit', [R::class, 'edit'])->whereNumber('id')->name('m.edit');
    Route::put('/m/{slug}/{id}', [R::class, 'update'])->whereNumber('id')->name('m.update');
    Route::delete('/m/{slug}/{id}', [R::class, 'destroy'])->whereNumber('id')->name('m.destroy');
    Route::post('/m/{slug}/{id}/act/{action}', [R::class, 'act'])->whereNumber('id')->name('m.act');
});
