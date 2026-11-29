<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->is_active) {
            if ($request->is('api/*') || $request->expectsJson()) {
                throw new ApiException('ACCOUNT_FROZEN_FRAUD', __('api.account_frozen'), 403);
            }

            // Website: a frozen account is signed out instead of carrying on with an old session
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('store.login')->withErrors(['phone' => __('api.account_frozen')]);
        }

        return $next($request);
    }
}
