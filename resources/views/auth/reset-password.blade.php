@extends('site.layouts.app')

@section('title', '| Nova senha')

@section('conteudo')
<main class="auth-page">
    <h1>Criar nova senha</h1>

    <form method="POST" action="{{ route('password.update') }}" class="auth-form" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <label>
            E-mail
            <input type="email" name="email" @error('email') aria-invalid="true" aria-describedby="reset-email-error" @enderror value="{{ old('email', $email) }}" required autocomplete="username">
        </label>
        @error('email') <p class="form-error" id="reset-email-error">{{ $message }}</p> @enderror

        <label>
            Nova senha
            <input type="password" name="password" aria-describedby="password-hint @error('password') reset-password-error @enderror" @error('password') aria-invalid="true" @enderror required autocomplete="new-password">
        </label>
        @include('auth.partials.password-hint')
        @error('password') <p class="form-error" id="reset-password-error">{{ $message }}</p> @enderror

        <label>
            Confirme a nova senha
            <input type="password" name="password_confirmation" required autocomplete="new-password">
        </label>

        <button type="submit">Salvar nova senha</button>
    </form>

    <p>O link não funciona? <a href="{{ route('password.request') }}">Pedir outro</a></p>
</main>
@endsection
