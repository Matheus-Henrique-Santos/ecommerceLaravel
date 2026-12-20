<?php

namespace App\Accounts;

use App\Models\User;
use App\Notifications\Account\PasswordChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Puts a new password in place and cuts every access obtained with the old one: API
 * tokens and "keep me connected" cookies here, open sessions in the next request of each
 * one (the AuthenticateSession middleware compares the password hash), and reset links
 * still waiting in an inbox.
 */
final class ChangePassword
{
    public function __invoke(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password): void {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $user->tokens()->delete();
            Password::deleteToken($user);
        });

        $user->notify(new PasswordChanged);
    }
}
