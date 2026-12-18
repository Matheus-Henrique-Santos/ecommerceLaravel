<section class="cart checkout">
    <form wire:submit="placeOrder" class="admin-form checkout-form" novalidate>
        <h2>Endereço de entrega</h2>
        <p class="checkout-customer">Pedido em nome de <strong>{{ $customer->name }}</strong> ({{ $customer->email }})</p>

        @error('checkout')
            <p class="checkout-alert" role="alert">{{ $message }}</p>
        @enderror

        <div class="admin-form-row">
            <label>
                CEP
                <input type="text" wire:model="form.zipCode" inputmode="numeric" autocomplete="postal-code" placeholder="00000-000" maxlength="9">
            </label>
            <label>
                Estado
                <select wire:model="form.state" autocomplete="address-level1">
                    <option value="">Selecione</option>
                    @foreach ($states as $state)
                        <option value="{{ $state }}">{{ $state }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        @error('form.zipCode') <p class="form-error">{{ $message }}</p> @enderror
        @error('form.state') <p class="form-error">{{ $message }}</p> @enderror

        <label>
            Endereço
            <input type="text" wire:model="form.street" autocomplete="address-line1">
        </label>
        @error('form.street') <p class="form-error">{{ $message }}</p> @enderror

        <div class="admin-form-row">
            <label>
                Número
                <input type="text" wire:model="form.number">
            </label>
            <label>
                Complemento (opcional)
                <input type="text" wire:model="form.complement" autocomplete="address-line2">
            </label>
        </div>
        @error('form.number') <p class="form-error">{{ $message }}</p> @enderror
        @error('form.complement') <p class="form-error">{{ $message }}</p> @enderror

        <div class="admin-form-row">
            <label>
                Bairro
                <input type="text" wire:model="form.district">
            </label>
            <label>
                Cidade
                <input type="text" wire:model="form.city" autocomplete="address-level2">
            </label>
        </div>
        @error('form.district') <p class="form-error">{{ $message }}</p> @enderror
        @error('form.city') <p class="form-error">{{ $message }}</p> @enderror

        @if ($requiresDocument)
            <h2>Pagamento por boleto</h2>
            <label>
                CPF ou CNPJ de quem vai pagar
                <input type="text" wire:model="form.document" autocomplete="off" autocapitalize="characters" spellcheck="false"
                       maxlength="18" placeholder="000.000.000-00" aria-describedby="document-hint"
                       @error('form.document') aria-invalid="true" @enderror>
            </label>
            <p id="document-hint" class="form-hint">O boleto é emitido em nome do pagador e vence em alguns dias; o pedido fica reservado até lá.</p>
            @error('form.document') <p class="form-error">{{ $message }}</p> @enderror
        @endif

        <div class="admin-form-actions">
            <button type="submit" wire:loading.attr="disabled">Confirmar pedido</button>
            <a href="{{ route('site.cart') }}">Voltar ao carrinho</a>
        </div>
    </form>

    <aside class="cart-summary">
        <h2>Resumo</h2>
        <ul class="checkout-lines">
            @foreach ($lines as $line)
                <li wire:key="checkout-line-{{ $line->product->id }}">
                    <span>{{ $line->quantity }}× {{ $line->product->name }}</span>
                    <span>{{ $line->subtotal()->format() }}</span>
                </li>
            @endforeach
        </ul>

        @if ($coupon)
            <p class="checkout-coupon-applied">
                Cupom <strong>{{ $coupon->code }}</strong> ({{ $coupon->describe() }})
                <button type="button" wire:click="removeCoupon" class="link-button">Remover</button>
            </p>
        @else
            <form wire:submit="applyCoupon" class="checkout-coupon" novalidate>
                <label for="coupon-code">Cupom de desconto</label>
                <div>
                    <input id="coupon-code" type="text" wire:model="couponCode" autocomplete="off" maxlength="32">
                    <button type="submit" wire:loading.attr="disabled">Aplicar</button>
                </div>
            </form>
        @endif
        @error('couponCode') <p class="form-error" role="alert">{{ $message }}</p> @enderror

        <dl class="checkout-totals">
            <dt>Subtotal</dt>
            <dd>{{ $subtotal->format() }}</dd>
            @unless ($discount->isZero())
                <dt>Desconto</dt>
                <dd>− {{ $discount->format() }}</dd>
            @endunless
            <dt>Total</dt>
            <dd><strong>{{ $total->format() }}</strong></dd>
        </dl>
    </aside>
</section>
