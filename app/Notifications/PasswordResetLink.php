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

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage())
            ->mailer('password_reset')
            ->subject($this->accountSetup ? 'Welcome to CompliTrack — Set up your account' : 'CompliTrack password reset')
            ->greeting($this->fullName ? 'Hello, '.$this->fullName.'!' : 'Hello!')
            ->line($this->accountSetup
                ? 'Your CompliTrack account has been created by an authorized administrator. Set your personal password to get started.'
                : 'A password reset was requested for your CompliTrack account.')
            ->line('This secure link expires in 10 minutes and can be used once.')
            ->action($this->accountSetup ? 'Set Up My Account' : 'Reset Password', $this->resetUrl)
            ->line($this->accountSetup
                ? 'If you were not expecting this invitation, contact your system administrator.'
                : 'If you did not request this, no action is needed.')
            ->salutation("Regards,  \nCompliTrack Team");

        return $mail;
    }
}