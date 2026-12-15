@extends('site.layouts.app')

@section('title', '| Contato')

@section('conteudo')
<main class="content-page contact-page">
    <h1>Fale com a gente</h1>

    <p class="content-lead">
        Dúvidas sobre um produto, um pedido ou uma troca? Mande uma mensagem: respondemos em até 1 dia útil
        no e-mail que você informar.
    </p>

    <div class="contact-grid">
        <section aria-labelledby="contato-form-titulo">
            <h2 id="contato-form-titulo">Envie uma mensagem</h2>

            @if (session('contact_status'))
                <p class="form-success" role="status">{{ session('contact_status') }}</p>
            @endif

            <form method="POST" action="{{ route('contact.store') }}" class="auth-form contact-form" novalidate>
                @csrf

                <label for="contact-name">Nome</label>
                <input id="contact-name" type="text" name="name" maxlength="120" required autocomplete="name"
                       value="{{ old('name', auth()->user()?->name) }}"
                       @error('name') aria-invalid="true" aria-describedby="contact-name-error" @enderror>
                @error('name') <p class="form-error" id="contact-name-error">{{ $message }}</p> @enderror

                <label for="contact-email">E-mail</label>
                <input id="contact-email" type="email" name="email" maxlength="255" required autocomplete="email"
                       value="{{ old('email', auth()->user()?->email) }}"
                       @error('email') aria-invalid="true" aria-describedby="contact-email-error" @enderror>
                @error('email') <p class="form-error" id="contact-email-error">{{ $message }}</p> @enderror

                <label for="contact-subject">Assunto</label>
                <select id="contact-subject" name="subject" required
                        @error('subject') aria-invalid="true" aria-describedby="contact-subject-error" @enderror>
                    <option value="">Escolha…</option>
                    @foreach ($subjects as $subject)
                        <option value="{{ $subject->value }}" @selected(old('subject') === $subject->value)>{{ $subject->label() }}</option>
                    @endforeach
                </select>
                @error('subject') <p class="form-error" id="contact-subject-error">{{ $message }}</p> @enderror

                <label for="contact-order">Número do pedido <span class="field-optional">(opcional)</span></label>
                <input id="contact-order" type="text" name="order_number" maxlength="40" value="{{ old('order_number') }}"
                       @error('order_number') aria-invalid="true" aria-describedby="contact-order-error" @enderror>
                @error('order_number') <p class="form-error" id="contact-order-error">{{ $message }}</p> @enderror

                <label for="contact-message">Mensagem</label>
                <textarea id="contact-message" name="message" rows="6" minlength="10" maxlength="2000" required
                          @error('message') aria-invalid="true" aria-describedby="contact-message-error" @enderror>{{ old('message') }}</textarea>
                @error('message') <p class="form-error" id="contact-message-error">{{ $message }}</p> @enderror

                <button type="submit">Enviar mensagem</button>
            </form>
        </section>

        <aside class="contact-info" aria-labelledby="contato-info-titulo">
            <h2 id="contato-info-titulo">Atendimento</h2>
            <dl>
                <dt>Horário</dt>
                <dd>Segunda a sexta, das 9h às 18h (horário de Brasília)</dd>
                <dt>Prazo de resposta</dt>
                <dd>Até 1 dia útil</dd>
                <dt>Pedidos</dt>
                <dd>Status e histórico em <a href="{{ route('orders.index') }}">Meus pedidos</a></dd>
                <dt>Trocas</dt>
                <dd>Regras em <a href="{{ route('site.sobre-nos') }}#trocas">Trocas e devoluções</a></dd>
            </dl>
            <p class="content-notice">Loja de demonstração: as mensagens chegam à caixa de e-mails de teste do ambiente (Mailpit), não a uma equipe real.</p>
        </aside>
    </div>
</main>
@endsection
