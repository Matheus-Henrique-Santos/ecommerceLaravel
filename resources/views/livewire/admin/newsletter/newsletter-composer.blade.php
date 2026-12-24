@use('App\Calendar\BusinessDays')
<section class="admin-manager">
    @include('livewire.admin.partials.feedback')

    <form wire:submit="send" wire:confirm="Enviar para {{ $subscribers }} {{ $subscribers === 1 ? 'inscrito' : 'inscritos' }}? Não dá para desfazer." class="admin-form" novalidate x-data="newsletterDraft" x-on:input="keep" x-on:newsletter-sent.window="forget">
        <p>{{ $subscribers }} {{ $subscribers === 1 ? 'pessoa inscrita' : 'pessoas inscritas' }}. No máximo uma newsletter por semana, como o rodapé da loja promete.</p>
        @if ($refusal !== null)
            <p>{{ $refusal }} Você já pode escrever e mandar o teste: o rascunho fica guardado neste navegador.</p>
        @endif

        <label>
            Assunto
            {{-- Enter here would send the newsletter to everyone: it goes only by the button, with the confirmation. --}}
            <input type="text" wire:model="subject" maxlength="120" required x-on:keydown.enter.prevent @error('subject') aria-invalid="true" aria-describedby="newsletter-subject-error" @enderror>
        </label>
        @error('subject') <p class="form-error" id="newsletter-subject-error">{{ $message }}</p> @enderror

        <label>
            Texto
            <textarea wire:model="body" rows="12" required aria-describedby="newsletter-body-hint @error('body') newsletter-body-error @enderror" @error('body') aria-invalid="true" @enderror></textarea>
        </label>
        <p id="newsletter-body-hint">Aceita Markdown: **negrito**, [texto](https://endereço), listas com hífen. Uma linha em branco separa os parágrafos. O link para cancelar a inscrição entra sozinho.</p>
        @error('body') <p class="form-error" id="newsletter-body-error">{{ $message }}</p> @enderror

        <div class="admin-form-actions">
            @if ($refusal === null)
                <button type="submit" wire:loading.attr="disabled">Enviar aos inscritos</button>
            @endif
            <button type="button" class="cart-remove" wire:click="sendTest" wire:loading.attr="disabled" data-validates>Enviar teste para mim</button>
        </div>
    </form>

    <h2>Enviadas</h2>
    @if ($withoutCopy > 0)
        <p>{{ $withoutCopy === 1 ? 'Falta 1 pessoa' : "Faltam {$withoutCopy} pessoas" }} na última newsletter: o envio ainda está em curso ou os e-mails não saíram.
            <button type="button" class="cart-remove" wire:click="resume" wire:loading.attr="disabled">Continuar envio</button></p>
    @endif
    <div class="table-scroll">
    <table class="cart-table">
        <thead>
            <tr>
                <th scope="col">Assunto</th>
                <th scope="col">Data</th>
                <th scope="col">Destinatários</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($issues as $issue)
                <tr wire:key="issue-{{ $issue->id }}">
                    <td class="order-line">{{ $issue->subject }}</td>
                    <td data-label="Data">{{ $issue->sent_at->copy()->timezone(BusinessDays::TIMEZONE)->format('d/m/Y H:i') }}</td>
                    <td data-label="Destinatários">{{ $issue->recipients_count }}</td>
                </tr>
            @empty
                <tr><td colspan="3">Nenhuma newsletter enviada ainda.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
</section>
