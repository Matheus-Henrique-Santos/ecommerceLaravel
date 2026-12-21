{{-- What AppServiceProvider asks of a new password (Password::defaults). --}}
<p class="form-hint" id="password-hint">{{ app()->isProduction()
    ? 'Pelo menos 8 caracteres, com letra maiúscula, minúscula e número. Senhas que já vazaram na internet são recusadas.'
    : 'Pelo menos 8 caracteres, com letras e números.' }}</p>
