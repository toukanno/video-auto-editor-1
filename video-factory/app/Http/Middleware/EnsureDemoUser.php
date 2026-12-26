<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureDemoUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null) {
            return $next($request);
        }

        // デモ認証は明示的に有効化したローカル環境に限る。
        abort_unless(
            app()->environment('local') && config('videofactory.demo_auth_enabled') === true,
            401,
        );

        $user = User::firstOrCreate(
            ['email' => 'demo@example.com'],
            ['name' => 'Demo User', 'password' => Str::random(64)],
        );

        Auth::login($user);
        $request->session()->regenerate();

        return $next($request);
    }
}
