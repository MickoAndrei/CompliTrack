<?php

namespace App\Http\Middleware;

use App\Services\SystemOperationLock;
use App\Services\SystemSettingsService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SystemAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $request->is('api/v1/auth/login', 'api/v1/auth/logout', 'logout')
            && $user && ! $user->isActive && (int) $user->roleId !== 0) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            $message = 'Your account is currently inactive. Please contact your system administrator for assistance.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 401);
            }

            return redirect('/login')->withErrors(['email' => $message]);
        }

        if ($user && $user->passwordChangeRequired
            && ! $request->is('account/setup', 'account/setup/password', 'logout', 'api/v1/auth/logout')) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'Set your password before continuing.'], 403);
            }
            return redirect()->route('account.setup');
        }

        if (! $request->is('api/v1/auth/login', 'api/v1/auth/logout', 'logout')
            && $user && (int) $user->roleId !== 0
            && (app(SystemSettingsService::class)->read()['maintenanceEnabled'] ?? false)) {
            abort(503, 'CompliTrack is undergoing maintenance. Please try again later.');
        }

        // Settings operations acquire their own exclusive lock after authorization.
        if ($request->is('api/v1/settings', 'api/v1/settings/*')) {
            return $next($request);
        }

        return app(SystemOperationLock::class)->run(fn () => $next($request), false);
    }
}
