<?php

namespace App\Services;

use App\Models\PasswordResetToken;
use App\Models\User;
use App\Notifications\PasswordResetLink;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class PasswordResetService
{
    public function redeem(\Illuminate\Http\Request $request, string $email, string $token, string $password, string $action): bool
    {
        $consumed = \Illuminate\Support\Facades\DB::connection('mongodb')->transaction(function () use ($request, $email, $token, $password, $action) {
            $reset = PasswordResetToken::where('email', $email)->where('token', hash('sha256', $token))
                ->where('createdAt', '>=', now()->subMinutes(10))->first();
            if (!$reset) return null;
            $user = User::where('email', $email)->where('isActive', true)->first();
            if (!$user) { $reset->delete(); return null; }
            if ($reset->purpose === 'account_setup' && (string) $reset->userId !== (string) $user->getKey()) return null;
            if ($reset->purpose === 'account_setup') $user->email_verified_at = now()->utc();
            // Hash once with the configured policy; the model validates pre-hashed values.
            $user->password = \Illuminate\Support\Facades\Hash::make($password);
            $user->passwordChangeRequired = false;
            $user->passwordChangedAt = now()->utc();
            $user->save();
            $reset->delete();
            app(AuditLogService::class)->record($request, $action, 'user', $user->getKey());
            return $reset->token;
        });
        if ($consumed === null) return false;
        // Tracking is advisory. Its outage cannot turn a committed password reset into a failure.
        try { $this->complete($consumed); } catch (\Throwable $exception) { report($exception); }
        return true;
    }

    public function createWatch(): string
    {
        $watch = bin2hex(random_bytes(32));
        Cache::put('password-reset-watch:'.hash('sha256', $watch), 'pending', now()->addMinutes(10));

        return $watch;
    }

    public function status(string $watch): string
    {
        return Cache::get('password-reset-watch:'.hash('sha256', $watch), 'expired');
    }

    public function complete(string $resetHash): void
    {
        $watchHash = Cache::pull('password-reset-watch-for:'.$resetHash);
        if ($watchHash) {
            Cache::put('password-reset-watch:'.$watchHash, 'completed', now()->addMinutes(10));
        }
    }

    public function send(User $user, ?string $watch = null, bool $accountSetup = false): void
    {
        $token = Str::random(64);
        PasswordResetToken::updateOrCreate(
            ['email' => strtolower($user->email)],
            ['token' => hash('sha256', $token), 'createdAt' => now()->utc(),
                'purpose' => $accountSetup ? 'account_setup' : 'password_reset',
                'userId' => $accountSetup ? (string) $user->getKey() : null],
        );

        if ($watch) {
            Cache::put('password-reset-watch-for:'.hash('sha256', $token), hash('sha256', $watch), now()->addMinutes(10));
        }

        // The configured public URL is authoritative, including when requested from localhost.
        $resetUrl = rtrim(config('app.url'), '/').route('password.reset.form', [
            'email' => strtolower($user->email),
            'token' => $token,
        ], false);

        try {
            Notification::route('mail', $user->email)
                ->notify(new PasswordResetLink($resetUrl, $user->fullName, $accountSetup));
        } catch (\Throwable $exception) {
            if (!$accountSetup) throw $exception;
            throw new \App\Exceptions\AccountSetupDeliveryException('Account setup email submission failed.', 0, $exception);
        }
    }
}
