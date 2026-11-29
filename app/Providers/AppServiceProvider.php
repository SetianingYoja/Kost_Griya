<?php

namespace App\Providers;

use App\Models\TipeKamar;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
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
        Schema::defaultStringLength(191);

        // Data tipe kamar untuk footer
        View::composer('layouts.app', function ($view) {
            $view->with('footerTipeKamars', TipeKamar::orderBy('id')->get());
        });

        // Ensure password reset links use the correct route for pengelola
        ResetPassword::createUrlUsing(function ($notifiable, $token) {
            return route('pengelola.password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);
        });
    }
}
