<?php

namespace App\Notifications\Account;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Notifications\Messages\MailMessage;
use SensitiveParameter;

/**
 * The link to choose a new password. Encrypted in the queue: whoever reads the jobs
 * table must not be able to take over an account.
 */
final class ResetPasswordLink extends AccountNotification implements ShouldBeEncrypted
{
    public function __construct(#[SensitiveParameter] public string $token) {}

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Crie uma nova senha')
            ->markdown('mail.account.reset-password', [
                'resetUrl' => route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]),
                'minutes' => (int) config('auth.passwords.users.expire'),
            ]);
    }
}
