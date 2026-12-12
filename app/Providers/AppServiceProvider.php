<?php

namespace App\Providers;

use App\Models\KonfigurasiSistem;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.app', function ($view): void {
            $settings = Schema::hasTable('konfigurasi_sistem')
                ? KonfigurasiSistem::query()->pluck('nilai', 'kunci')
                : collect();

            $view->with('settings', $settings);
        });
    }
}
