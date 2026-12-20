<?php

namespace App\Notifications\Account;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the owner of the account, who may not be the one who changed the password.
 */
final class PasswordChanged extends AccountNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Sua senha foi alterada')
            ->markdown('mail.account.password-changed', ['forgotUrl' => route('password.request')]);
    }
}
