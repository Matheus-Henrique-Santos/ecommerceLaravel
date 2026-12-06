<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public const MAX_ATTEMPTS = 5;

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['login' => 'usuário ou e-mail'];
    }

    /**
     * The login field takes either the e-mail or the user name (any case).
     *
     * @return array<string, mixed>
     */
    private function credentials(): array
    {
        $login = trim($this->string('login')->toString());

        if (str_contains($login, '@')) {
            // Sign up stores e-mails in lower case; PostgreSQL compares them case-sensitively.
            return ['email' => Str::lower($login), 'password' => $this->string('password')->toString()];
        }

        return [
            /** @param Builder<User> $query */
            'username' => fn (Builder $query) => $query->whereRaw('lower(username) = ?', [mb_strtolower($login)]),
            'password' => $this->string('password')->toString(),
        ];
    }

    /**
     * Attempts to authenticate, throttling by login + IP so a single
     * client cannot brute-force one account.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->credentials(), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'login' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * @throws ValidationException
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'login' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower(trim($this->string('login')->toString())).'|'.$this->ip());
    }
}
