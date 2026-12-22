<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // The SPA owns the reset page; point the notification at the frontend.
        ResetPassword::createUrlUsing(fn ($notifiable, string $token) => rtrim(
            env('FRONTEND_URL', 'http://localhost:3000'), '/'
        ).'/reset-password/'.$token.'?email='.urlencode($notifiable->getEmailForPasswordReset()));
    }
}
