<footer class="site-footer">
    <div class="color-gray-text">
        <p class="footer-brand">Furniture.</p>
        <p>Móveis, decoração e eletrônicos para a casa.</p>
        <p>Loja de demonstração · projeto de portfólio</p>
    </div>
    <nav class="color-gray-text" aria-labelledby="footer-links-title">
        <p class="footer-title" id="footer-links-title">Links</p>
        <p class="options-footer"><a href="{{ route('site.index') }}">Home</a></p>
        <p class="options-footer"><a href="{{ route('site.shop') }}">Shop</a></p>
        <p class="options-footer"><a href="{{ route('site.sobre-nos') }}">Sobre</a></p>
        <p class="options-footer"><a href="{{ route('site.contato') }}">Contato</a></p>
    </nav>
    <nav class="color-gray-text" aria-labelledby="footer-help-title">
        <p class="footer-title" id="footer-help-title">Ajuda</p>
        <p class="options-footer"><a href="{{ route('site.sobre-nos') }}#pagamento">Formas de pagamento</a></p>
        <p class="options-footer"><a href="{{ route('site.sobre-nos') }}#trocas">Trocas e devoluções</a></p>
        <p class="options-footer"><a href="{{ route('site.sobre-nos') }}#privacidade">Privacidade</a></p>
    </nav>
    <div class="color-gray-text footer-newsletter" id="newsletter">
        <p class="footer-title" id="newsletter-title">Newsletter</p>
        <p>Novidades e cupons, no máximo uma vez por semana.</p>

        @if (session('newsletter_status'))
            <p class="form-success" role="status">{{ session('newsletter_status') }}</p>
        @endif

        <form method="POST" action="{{ route('newsletter.subscribe') }}" class="newsletter-form" aria-labelledby="newsletter-title" novalidate>
            @csrf
            <label for="newsletter-email" class="sr-only">Seu e-mail para a newsletter</label>
            <input id="newsletter-email" class="input-Newsletter" type="email" name="newsletter_email" maxlength="255"
                   placeholder="Seu e-mail" autocomplete="email" required value="{{ old('newsletter_email') }}"
                   @error('newsletter_email', 'newsletter') aria-invalid="true" aria-describedby="newsletter-email-error" @enderror>
            <button type="submit">Assinar</button>
        </form>
        @error('newsletter_email', 'newsletter')
            <p class="form-error" id="newsletter-email-error">{{ $message }}</p>
        @enderror
    </div>
</footer>
