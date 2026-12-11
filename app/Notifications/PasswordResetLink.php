<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetLink extends Notification
{
    public function __construct(private readonly string $resetUrl,
        private readonly ?string $fullName = null,
        private readonly bool $accountSetup = false,
    )
    {
    }

    public static function forAccountActivation(string $email, string $token, ?string $fullName = null): self
    {
        $url = rtrim(config('app.url'), '/').route('account.activate', [
            'email' => $email,
            'token' => $token,
        ], false);

        return new self($url, $fullName, accountSetup: true);
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage())
            ->mailer('password_reset')
            ->subject($this->accountSetup ? 'Activate your CompliTrack account' : 'CompliTrack password reset')
            ->greeting($this->fullName ? 'Hello, '.$this->fullName.'!' : 'Hello!')
            ->line($this->accountSetup
                ? 'Your CompliTrack account has been created by an authorized administrator. Activate your account and choose your personal password to get started.'
                : 'A password reset was requested for your CompliTrack account.')
            ->line($this->accountSetup ? 'This secure link expires in 24 hours and can be used once.' : 'This secure link expires in 10 minutes and can be used once.')
            ->action($this->accountSetup ? 'Activate Account' : 'Reset Password', $this->resetUrl)
            ->line($this->accountSetup
                ? 'If you were not expecting this invitation, contact your system administrator.'
                : 'If you did not request this, no action is needed.')
            ->salutation("Regards,  \nCompliTrack Team");

        return $mail;
    }
}
