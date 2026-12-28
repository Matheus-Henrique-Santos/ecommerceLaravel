<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\SendPasswordResetLink;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ForgotPasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /** The answer never tells whether the e-mail has an account. */
    public function store(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        SendPasswordResetLink::dispatch($request->string('email')->toString());

        return redirect()->route('password.request')
            ->with('status', 'Se houver uma conta com este e-mail, o link para criar uma nova senha chega em instantes. Confira também o spam.');
    }
}
