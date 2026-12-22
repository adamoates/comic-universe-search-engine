<?php

namespace App\Providers;

use App\Services\ComicVineService;
use App\Services\MarvelService;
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
        $this->app->singleton(MarvelService::class);
        $this->app->singleton(ComicVineService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // The SPA owns the reset page; point the notification at the frontend.
        ResetPassword::createUrlUsing(fn ($notifiable, string $token) => rtrim(
            config('app.frontend_url'), '/'
        ).'/reset-password/'.$token.'?email='.urlencode($notifiable->getEmailForPasswordReset()));
    }
}
