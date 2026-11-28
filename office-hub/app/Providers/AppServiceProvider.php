<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Sign-in limits: 5 tries a minute per email (stops password guessing), and a
        // generous 60 a minute per IP (a whole office often shares one internet IP).
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by('e:'.Str::lower((string) $r->input('email'))),
            Limit::perMinute(60)->by('ip:'.$r->ip()),
        ]);
    }
}
