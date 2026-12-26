<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDemoUser implements AuthenticatesRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        // ログイン画面がないため、HTML もリダイレクトせずに拒否する。
        if ($request->user() === null) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Unauthenticated.'], 401)
                : response('Unauthenticated.', 401);
        }

        return $next($request);
    }
}
