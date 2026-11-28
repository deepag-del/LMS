<?php

use App\Http\Controllers\Api\ApiController as A;
use Illuminate\Support\Facades\Route;

// Mobile app / integrations. Send "Authorization: Bearer <token>" and "Accept: application/json".
Route::post('/login', [A::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('/logout', [A::class, 'logout']);
    Route::get('/me', [A::class, 'user']);
    Route::get('/dashboard', [A::class, 'dashboard']);
    Route::post('/attendance/check-{dir}', [A::class, 'punch'])->whereIn('dir', ['in', 'out']);

    Route::get('/m/{slug}', [A::class, 'index']);
    Route::post('/m/{slug}', [A::class, 'store']);
    Route::get('/m/{slug}/{id}', [A::class, 'show'])->whereNumber('id');
    Route::put('/m/{slug}/{id}', [A::class, 'update'])->whereNumber('id');
    Route::delete('/m/{slug}/{id}', [A::class, 'destroy'])->whereNumber('id');
    Route::post('/m/{slug}/{id}/act/{action}', [A::class, 'act'])->whereNumber('id');
});
