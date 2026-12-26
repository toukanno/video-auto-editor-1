<?php

namespace App\Providers;

use App\Http\Middleware\AuthenticateDemoUser;
use App\Http\Middleware\EnsureDemoUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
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
        // 環境と設定の読み込み後に登録し、本番の処理経路からデモ機能を外す。
        Route::aliasMiddleware('demo.auth', EnsureDemoUser::enabled()
            ? EnsureDemoUser::class
            : AuthenticateDemoUser::class);

        Gate::guessPolicyNamesUsing(fn (string $modelClass) => 'App\\Policies\\'.class_basename($modelClass).'Policy');
    }
}
