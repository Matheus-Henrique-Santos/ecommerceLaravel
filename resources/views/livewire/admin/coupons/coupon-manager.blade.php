@use('App\Calendar\BusinessDays')
@use('App\Enums\CouponType')
<section class="admin-manager">
    @if ($notice !== '')
        <p class="admin-notice" role="status" tabindex="-1" wire:key="notice-{{ md5($notice) }}" x-data x-init="$el.focus()">{{ $notice }}</p>
    @elseif ($problem !== '')
        <p class="checkout-alert" role="alert" tabindex="-1" wire:key="problem-{{ md5($problem) }}" x-data x-init="$el.focus()">{{ $problem }}</p>
    @endif

    <form wire:submit="save" class="admin-form" novalidate>
        <h2>{{ $form->couponId === null ? 'Novo cupom' : 'Editar cupom' }}</h2>
        <div class="admin-form-row">
            <div>
                <label>
                    Código
                    <input type="text" wire:model="form.code" wire:key="code-{{ $form->couponId ?? 'new' }}" @if ($form->couponId !== null) x-data x-init="$el.focus()" @endif maxlength="32" autocomplete="off" required @error('form.code') aria-invalid="true" aria-describedby="coupon-code-error" @enderror>
                </label>
                @error('form.code') <p class="form-error" id="coupon-code-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label>
                    Tipo
                    <select wire:model.live="form.type" @error('form.type') aria-invalid="true" aria-describedby="coupon-type-error" @enderror>
                        @foreach ($types as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </label>
                @error('form.type') <p class="form-error" id="coupon-type-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label>
                    {{ $form->type === CouponType::Percentage->value ? 'Desconto (%)' : 'Desconto (R$)' }}
                    <input type="text" inputmode="decimal" wire:model="form.value" placeholder="{{ $form->type === CouponType::Percentage->value ? '10' : '50,00' }}" required @error('form.value') aria-invalid="true" aria-describedby="coupon-value-error" @enderror>
                </label>
                @error('form.value') <p class="form-error" id="coupon-value-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label>
                    Compra mínima (R$)
                    <input type="text" inputmode="decimal" wire:model="form.minimum" placeholder="sem mínimo" @error('form.minimum') aria-invalid="true" aria-describedby="coupon-minimum-error" @enderror>
                </label>
                @error('form.minimum') <p class="form-error" id="coupon-minimum-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="admin-form-row">
            <div>
                <label>
                    Primeiro dia (opcional)
                    <input type="date" wire:model="form.startsOn" @error('form.startsOn') aria-invalid="true" aria-describedby="coupon-starts-error" @enderror>
                </label>
                @error('form.startsOn') <p class="form-error" id="coupon-starts-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label>
                    Último dia (opcional)
                    <input type="date" wire:model="form.endsOn" @error('form.endsOn') aria-invalid="true" aria-describedby="coupon-ends-error" @enderror>
                </label>
                @error('form.endsOn') <p class="form-error" id="coupon-ends-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label>
                    Limite de usos
                    <input type="number" min="1" step="1" wire:model="form.maxUses" placeholder="sem limite" @error('form.maxUses') aria-invalid="true" aria-describedby="coupon-max-uses-error" @enderror>
                </label>
                @error('form.maxUses') <p class="form-error" id="coupon-max-uses-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <label class="checkbox">
            <input type="checkbox" wire:model="form.oncePerCustomer">
            Um uso por cliente
        </label>

        <div class="admin-form-actions">
            <button type="submit" wire:loading.attr="disabled">Salvar</button>
            @if ($form->couponId !== null)
                <button type="button" class="cart-remove" wire:click="startOver">Desistir</button>
            @endif
        </div>
    </form>

    <div class="table-scroll">
    <table class="cart-table">
        <thead>
            <tr>
                <th scope="col">Cupom</th>
                <th scope="col">Regras</th>
                <th scope="col">Validade</th>
                <th scope="col">Usos</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="sr-only">Ações</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($coupons as $coupon)
                @php($situation = $coupon->situation())
                <tr wire:key="coupon-{{ $coupon->id }}">
                    <td class="order-line">{{ $coupon->code }}</td>
                    <td data-label="Regras"><span>
                        {{ $coupon->describe() }}
                        @if ($coupon->min_subtotal_cents > 0)
                            · a partir de {{ $coupon->minimumSubtotal()->format() }}
                        @endif
                        @if ($coupon->once_per_customer)
                            · um por cliente
                        @endif
                    </span>                    </td>
                    <td data-label="Validade"><span>
                        {{ $coupon->starts_at ? 'de '.$coupon->starts_at->copy()->timezone(BusinessDays::TIMEZONE)->format('d/m/Y') : '' }}
                        {{ $coupon->expires_at ? 'até '.$coupon->expires_at->copy()->timezone(BusinessDays::TIMEZONE)->format('d/m/Y') : ($coupon->starts_at ? '' : 'sem prazo') }}
                    </span></td>
                    <td data-label="Usos">{{ $coupon->times_used }}{{ $coupon->max_uses === null ? '' : ' de '.$coupon->max_uses }}</td>
                    <td data-label="Status"><span @class(['admin-status', 'is-inactive' => $situation !== 'Ligado'])>{{ $situation }}</span></td>
                    <td class="cart-actions">
                        <div class="admin-actions">
                            <button type="button" wire:click="edit({{ $coupon->id }})" aria-label="Editar {{ $coupon->code }}">Editar</button>
                            <button type="button" wire:click="toggleActive({{ $coupon->id }})" aria-label="{{ $coupon->is_active ? 'Desligar' : 'Ligar' }} {{ $coupon->code }}">{{ $coupon->is_active ? 'Desligar' : 'Ligar' }}</button>
                            @if ($coupon->orders_count === 0)
                                <button type="button" wire:click="delete({{ $coupon->id }})" wire:confirm="Remover o cupom {{ $coupon->code }}?" aria-label="Remover {{ $coupon->code }}">Remover</button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">Nenhum cupom ainda.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>

    {{ $coupons->links('pagination.store') }}
</section>
