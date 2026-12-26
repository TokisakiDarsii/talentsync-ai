<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Password::defaults(fn () => Password::min(8));

        // Reset links open the React page, which then calls POST /api/reset-password.
        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            return rtrim(config('recruitai.frontend_url'), '/').'/reset-password/'.$token
                .'?email='.urlencode($notifiable->getEmailForPasswordReset());
        });

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)->by(
            $request->ip().'|'.$request->string('email')->lower()->toString(),
        ));
    }
}