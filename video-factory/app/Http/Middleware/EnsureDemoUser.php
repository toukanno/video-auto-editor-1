<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureDemoUser extends AuthenticateDemoUser
{
    public static function enabled(): bool
    {
        // 開発用キャッシュが本番に残ると、Laravel は環境名もキャッシュから読み込む。
        return ! app()->configurationIsCached()
            && app()->isLocal()
            && config('videofactory.demo_auth_enabled') === true;
    }

    public function handle(Request $request, Closure $next): Response
    {
        // 古いルートから直接呼ばれても、本番や認証済みのリクエストは通常認証だけを使う。
        if (! self::enabled() || $request->user() !== null) {
            return parent::handle($request, $next);
        }

        $user = User::firstOrCreate(
            ['email' => 'demo@example.com'],
            ['name' => 'Demo User', 'password' => Str::random(64)],
        );

        // セッションには書き込まず、同一プロセスの次のリクエストにも引き継がない。
        $guard = Auth::guard();
        try {
            $guard->setUser($user);

            return parent::handle($request, $next);
        } finally {
            $guard->forgetUser();
        }
    }
}
