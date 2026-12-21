@extends('site.layouts.app')

@section('title', '| Trocar senha')

@section('conteudo')
<main class="auth-page">
    <h1>Trocar senha</h1>

    @if (session('status'))
        <p class="admin-notice" role="status">{{ session('status') }}</p>
    @endif

    <p>Ao trocar, os outros aparelhos em que você entrou são desconectados.</p>

    <form method="POST" action="{{ route('account.password.update') }}" class="auth-form" novalidate>
        @csrf
        @method('PUT')
        {{-- Tells password managers which account the new password belongs to. --}}
        <input type="text" name="username" value="{{ auth()->user()->email }}" autocomplete="username" hidden>

        <label>
            Senha atual
            <input type="password" name="current_password" @error('current_password') aria-invalid="true" aria-describedby="change-current-error" @enderror required autocomplete="current-password">
        </label>
        @error('current_password') <p class="form-error" id="change-current-error">{{ $message }}</p> @enderror

        <label>
            Nova senha
            <input type="password" name="password" aria-describedby="password-hint @error('password') change-password-error @enderror" @error('password') aria-invalid="true" @enderror required autocomplete="new-password">
        </label>
        @include('auth.partials.password-hint')
        @error('password') <p class="form-error" id="change-password-error">{{ $message }}</p> @enderror

        <label>
            Confirme a nova senha
            <input type="password" name="password_confirmation" required autocomplete="new-password">
        </label>

        <button type="submit">Trocar senha</button>
    </form>

    <p><a href="{{ route('password.request') }}">Esqueci minha senha atual</a></p>
</main>
@endsection
