<?php

namespace App\Http\Controllers\Auth;

use App\Accounts\ChangePassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class ResetPasswordController extends Controller
{
    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(ResetPasswordRequest $request, ChangePassword $changePassword): RedirectResponse
    {
        $status = Password::reset(
            $request->safe()->only(['email', 'password', 'token']),
            fn (User $user, string $password) => $changePassword($user, $password),
        );

        if ($status !== Password::PASSWORD_RESET) {
            // One message for an expired link, a used one and an e-mail without an account.
            throw ValidationException::withMessages([
                'email' => 'Este link não vale mais. Peça um novo em "Esqueci minha senha".',
            ]);
        }

        if (Auth::guard('web')->check()) {
            // The link may be opened by someone signed in, even into another account.
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        } else {
            // A visitor keeps the cart and the page they were going to (the checkout, often).
            $request->session()->regenerate();
        }

        return redirect()->route('login')->with('status', 'Senha alterada. Entre com a nova senha.');
    }
}
