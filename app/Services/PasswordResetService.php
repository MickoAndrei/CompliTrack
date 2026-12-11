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
    public const MINIMUM_PASSWORD_LENGTH = 8;

    public function redeem(\Illuminate\Http\Request $request, string $email, string $token, string $password, string $action): bool
    {
        $consumed = \Illuminate\Support\Facades\DB::connection('mongodb')->transaction(function () use ($request, $email, $token, $password, $action) {
            $reset = PasswordResetToken::where('email', $email)->where('token', hash('sha256', $token))
                ->where('createdAt', '>=', now()->subMinutes(10))->first();
            if (!$reset) return null;
            $user = User::where('email', $email)->where('isActive', true)->first();
            if (!$user) { $reset->delete(); return null; }
            if ($reset->purpose === 'account_setup' && (string) $reset->userId !== (string) $user->getKey()) return null;
            if ($reset->purpose === 'account_setup' || $user->passwordChangeRequired) $user->email_verified_at = now()->utc();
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
        $state = Cache::get('password-reset-watch:'.hash('sha256', $watch), 'expired');
        if (is_string($state) && str_starts_with($state, 'reset:')) {
            return Cache::has('password-reset-completed:'.substr($state, 6)) ? 'completed' : 'pending';
        }

        return $state;
    }

    public function complete(string $resetHash): void
    {
        Cache::put('password-reset-completed:'.$resetHash, true, now()->addMinutes(10));
        // Keep watches created before the shared-token tracking change working.
        $watchHash = Cache::pull('password-reset-watch-for:'.$resetHash);
        if ($watchHash) {
            Cache::put('password-reset-watch:'.$watchHash, 'completed', now()->addMinutes(10));
        }
    }

    private function watchReset(string $watch, string $resetHash, \DateTimeInterface $expiresAt): void
    {
        Cache::put('password-reset-watch:'.hash('sha256', $watch), 'reset:'.$resetHash, $expiresAt);
    }

    public function requestReset(User $user, ?string $watch = null): bool
    {
        $email = strtolower(trim($user->email));

        return Cache::lock('password-reset-request:'.hash('sha256', $email), 120)->block(5, function () use ($user, $email, $watch) {
            $existing = PasswordResetToken::where('email', $email)
                ->where('purpose', 'password_reset')
                ->where('createdAt', '>', now()->subMinutes(10))->first();

            if ($existing) {
                if ($watch) $this->watchReset($watch, $existing->token, $existing->createdAt->copy()->addMinutes(10));
                return false;
            }

            $this->send($user, $watch);
            return true;
        });
    }

    public function send(User $user, ?string $watch = null, bool $accountSetup = false): void
    {
        $email = strtolower($user->email);
        $token = Str::random(64);
        $reset = PasswordResetToken::updateOrCreate(
            ['email' => $email],
            ['token' => hash('sha256', $token), 'createdAt' => now()->utc(),
                'purpose' => $accountSetup ? 'account_setup' : 'password_reset',
                'userId' => $accountSetup ? (string) $user->getKey() : null],
        );

        // The configured public URL is authoritative, including when requested from localhost.
        $notification = $accountSetup
            ? PasswordResetLink::forAccountActivation($email, $token, $user->fullName)
            : new PasswordResetLink(rtrim(config('app.url'), '/').route('password.reset.form', [
                'email' => $email,
                'token' => $token,
            ], false), $user->fullName);

        try {
            Notification::route('mail', $user->email)->notify($notification);
        } catch (\Throwable $exception) {
            if (!$accountSetup) {
                PasswordResetToken::where('email', $email)->where('token', hash('sha256', $token))->delete();
                throw $exception;
            }
            throw new \App\Exceptions\AccountSetupDeliveryException('Account setup email submission failed.', 0, $exception);
        }

        if ($watch) $this->watchReset($watch, hash('sha256', $token), $reset->createdAt->copy()->addMinutes(10));
    }
}
