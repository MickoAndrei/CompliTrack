<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PasswordResetToken;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AccountActivationController extends Controller
{
    public function activate(Request $request)
    {
        // Email links have no tab context. Establish it before consuming the token,
        // so the resulting authenticated session belongs to the recipient's tab.
        if (!$request->attributes->has('complitrack.tab')) {
            return response()->view('auth.activation-entry')->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
        }

        $validator = validator($request->query(), [
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'size:64'],
        ]);
        if ($validator->fails()) {
            return redirect()->route('password.request')->with('status', 'This activation link is invalid. Request a password reset below or contact your administrator for a new invitation.')
                ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
        }
        $data = $validator->validated();

        $user = DB::connection('mongodb')->transaction(function () use ($request, $data) {
            $email = strtolower(trim($data['email']));
            $reset = PasswordResetToken::where('email', $email)->where('token', hash('sha256', $data['token']))
                ->where('purpose', 'account_setup')->where('createdAt', '>=', now()->subHours(24))->first();
            if (!$reset) return null;
            $user = User::where('email', $email)->where('isActive', true)->first();
            if (!$user || (string) $reset->userId !== (string) $user->getKey()) return null;

            $user->email_verified_at = now()->utc();
            $user->passwordChangeRequired = true;
            $user->lastLoginAt = now()->utc();
            $user->save();
            $reset->delete();
            app(AuditLogService::class)->record($request, 'Signed in', 'authentication', $user->getKey(), actor: $user);
            return $user;
        });

        if (!$user) {
            return redirect()->route('password.request')->with('status', 'This activation link is invalid or has expired. Request a password reset below or contact your administrator for a new invitation.')
                ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('account_setup_user', (string) $user->getKey());

        return redirect()->route('account.setup')->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function show(Request $request)
    {
        if (!$request->user()->passwordChangeRequired) return redirect('/profile');
        if ($request->session()->get('account_setup_user') !== (string) $request->user()->getKey()) {
            return redirect()->route('password.request')->with('status', 'Request a password reset to finish setting up your account.');
        }
        return response()->view('auth.account-setup')->header('Cache-Control', 'no-store');
    }

    public function setPassword(Request $request)
    {
        abort_unless($request->user()->passwordChangeRequired
            && $request->session()->get('account_setup_user') === (string) $request->user()->getKey(), 403);
        $data = $request->validate(['password' => ['required', 'string', 'min:12', 'confirmed']]);
        $user = $request->user();
        DB::connection('mongodb')->transaction(function () use ($request, $data, $user) {
            $user->password = Hash::make($data['password']);
            $user->passwordChangeRequired = false;
            $user->passwordChangedAt = now()->utc();
            $user->save();
            app(AuditLogService::class)->record($request, 'Changed account password', 'user', $user->getKey(), actor: $user);
        });
        $request->session()->forget('account_setup_user');
        $request->session()->regenerate();

        return redirect(match ((int) $user->roleId) {
            0 => '/super-admin/dashboard', 1 => '/admin/dashboard', 2 => '/auditor/dashboard', 3 => '/auditee/dashboard',
            default => '/profile',
        });
    }
}
