@use('App\Enums\OrderStatus')
@use('App\Enums\PaymentStatus')
@use('App\Models\Order')
@php($payment = $order->payment)
<div class="admin-order">
    @include('livewire.admin.partials.feedback')

    <p>
        <span class="order-status is-{{ $order->status->value }}">{{ $order->status->label() }}</span>
        · Feito em {{ $order->placedAtLabel() }}
        @if ($order->shipped_at)
            · Enviado em {{ Order::localTime($order->shipped_at) }}
        @endif
        @if ($order->delivered_at)
            · Entregue em {{ Order::localTime($order->delivered_at) }}
        @endif
        @if ($order->returned_at)
            · Devolvido em {{ Order::localTime($order->returned_at) }}
        @endif
    </p>

    @php($itemsById = $order->items->keyBy('id'))
    @if ($order->returns->isNotEmpty())
        <section class="order-returns" aria-label="Devoluções">
            @foreach ($order->returns->sortBy('id') as $return)
                <div class="order-return" wire:key="return-{{ $return->id }}">
                    <p><strong>{{ $order->returns->count() > 1 ? 'Devolução '.$loop->iteration.' em ' : 'Devolução em ' }}{{ Order::localTime($return->created_at) }}</strong> · Valor dos itens: {{ $return->refund()->format() }}</p>
                    <p><strong>Motivo da devolução:</strong></p>
                    <p class="return-reason">{{ $return->reason }}</p>
                    <ul class="return-items">
                        @foreach ($return->items as $line)
                            <li>{{ $line->quantity }} × {{ $itemsById[$line->order_item_id]?->product_name }} — {{ $line->restocked ? 'voltou ao estoque' : 'com avaria, não voltou ao estoque' }}</li>
                        @endforeach
                    </ul>
                    @if ($return->returnedBy)
                        <p>Devolução registrada por {{ $return->returnedBy->name }}.</p>
                    @endif
                </div>
            @endforeach
        </section>
    @elseif ($order->status === OrderStatus::Returned)
        {{-- Returned before the returns were recorded item by item. --}}
        <p><strong>Motivo da devolução:</strong></p>
        <p class="return-reason">{{ $order->return_reason }}</p>
        <p>{{ $order->return_restocked ? 'Os itens voltaram ao estoque.' : 'Os itens não voltaram ao estoque.' }}{{ $order->returnedBy ? ' Devolução registrada por '.$order->returnedBy->name.'.' : '' }}</p>
    @endif

    @if ($order->tracking_code)
        <p>Código de rastreio: <strong>{{ $order->tracking_code }}</strong></p>
    @endif

    <section class="boleto-box" aria-labelledby="order-actions-title">
        <h2 id="order-actions-title">Próximo passo</h2>

        @if ($order->status === OrderStatus::Paid)
            {{-- One key per form: reusing the element would keep the confirmation of the previous one. --}}
            <form wire:key="ship-form" wire:submit="ship" wire:confirm="Marcar como enviado? O cliente é avisado por e-mail e o pedido não pode mais ser cancelado." class="admin-form" novalidate>
                <label>
                    Código de rastreio (opcional)
                    <input type="text" wire:model="trackingCode" maxlength="60" autocomplete="off" @error('trackingCode') aria-invalid="true" aria-describedby="tracking-code-error" @enderror>
                </label>
                @error('trackingCode') <p class="form-error" id="tracking-code-error">{{ $message }}</p> @enderror
                <div class="admin-form-actions">
                    <button type="submit" wire:loading.attr="disabled">Marcar como enviado</button>
                </div>
            </form>
        @elseif ($order->status === OrderStatus::Shipped)
            <form wire:key="tracking-form" wire:submit="correctTrackingCode" class="admin-form" novalidate>
                <label>
                    Código de rastreio
                    <input type="text" wire:model="trackingCode" maxlength="60" autocomplete="off" @error('trackingCode') aria-invalid="true" aria-describedby="tracking-code-error" @enderror>
                </label>
                @error('trackingCode') <p class="form-error" id="tracking-code-error">{{ $message }}</p> @enderror
                <div class="admin-form-actions">
                    <button type="submit" class="cart-remove" wire:loading.attr="disabled">Salvar código</button>
                </div>
            </form>
            <p>Confirme quando o cliente receber: o prazo de desistência de 7 dias conta a partir dessa data.</p>
            <div class="boleto-actions">
                <button type="button" class="admin-button" wire:click="deliver" wire:loading.attr="disabled" wire:confirm="Confirmar que o cliente recebeu o pedido? Não dá para desfazer.">Marcar como entregue</button>
            </div>
        @elseif ($order->isRefundPending() && ! $order->status->acceptsReturn())
            @include('livewire.admin.orders.refund-form')
        @elseif ($received && $payment?->status === PaymentStatus::Pending)
            <p class="checkout-alert">
                O provedor confirmou <strong>{{ $received->format() }}</strong>, mas a cobrança é de {{ $payment->amount()->format() }}, então o pedido não foi aprovado.
                {{ $order->status === OrderStatus::Pending ? 'Combine com o cliente. Se cancelar, o valor terá de ser devolvido.' : 'O valor terá de ser devolvido: o reembolso aparece aqui em alguns minutos.' }}
            </p>
        @elseif ($order->status === OrderStatus::Pending)
            <p>Aguardando a confirmação do pagamento. Sem ela, o pedido é cancelado sozinho no fim do prazo.</p>
        @elseif ($order->status->acceptsReturn())
            @if ($order->isRefundPending())
                <h3>Reembolso</h3>
                @include('livewire.admin.orders.refund-form')
                <h3>Nova devolução</h3>
            @endif
            @php($withinWithdrawal = $order->withdrawalDeadline()?->isFuture())
            @if ($withinWithdrawal)
                <p>O cliente pode desistir da compra até <strong>{{ $order->withdrawalDeadline()->format('d/m/Y') }}</strong>. Quando os itens voltarem, registre a devolução aqui.</p>
            @else
                <p class="checkout-alert">O prazo de desistência acabou{!! $order->withdrawalDeadline() ? ' em <strong>'.e($order->withdrawalDeadline()->format('d/m/Y')).'</strong>' : '' !!}. Registre uma devolução só se a loja aceitou os itens de volta (por exemplo, por defeito).</p>
            @endif
            {{-- The confirmation comes back from the server only after the reason is valid (registerReturn → return-ready). --}}
            <form wire:key="return-form" wire:submit="registerReturn" class="admin-form" novalidate
                  x-data x-on:return-ready.window="if (window.confirm($event.detail.items + ' ' + $el.dataset.confirm)) $wire.confirmReturn()"
                  data-confirm="Registrar a devolução do pedido {{ $order->number }}? Não dá para desfazer: confira se os itens voltam ou não ao estoque.{{ $withinWithdrawal ? '' : ' O pedido está fora do prazo de desistência.' }}{{ $payment?->status->wasReceived() ? ' O valor dos itens devolvidos terá de ser devolvido ao cliente.' : '' }}">
                <label>
                    Motivo da devolução
                    <textarea wire:model="returnReason" rows="3" required maxlength="{{ \App\Orders\ReturnOrder::MAX_REASON_LENGTH }}" @error('returnReason') aria-invalid="true" aria-describedby="return-reason-error" @enderror></textarea>
                </label>
                @error('returnReason') <p class="form-error" id="return-reason-error">{{ $message }}</p> @enderror
                <fieldset class="return-lines" @error('returnQuantities') aria-describedby="return-quantities-error" @enderror>
                    <legend>Itens que voltaram</legend>
                    <p class="form-hint">Informe quantas unidades de cada item voltaram (0 para as que ficaram com o cliente). Marque "Avariado" se não podem ser vendidas de novo.</p>
                    @foreach ($order->items as $item)
                        @continue($item->returnableQuantity() === 0)
                        <div class="return-line" wire:key="return-line-{{ $item->id }}">
                            <label>
                                {{ $item->product_name }} <span class="product-sku">{{ $item->sku }}</span>
                                <input type="number" min="0" max="{{ $item->returnableQuantity() }}" step="1" inputmode="numeric" wire:model="returnQuantities.{{ $item->id }}"
                                       @error('returnQuantities.'.$item->id) aria-invalid="true" aria-describedby="return-line-{{ $item->id }}-left return-line-{{ $item->id }}-error" @else aria-describedby="return-line-{{ $item->id }}-left" @enderror>
                            </label>
                            <span class="form-hint" id="return-line-{{ $item->id }}-left">de {{ $item->returnableQuantity() }} {{ $item->returned_quantity > 0 ? ($item->returnableQuantity() > 1 ? 'que restam' : 'que resta') : ($item->quantity > 1 ? 'unidades' : 'unidade') }}</span>
                            <label class="checkbox">
                                <input type="checkbox" wire:model="returnDamaged.{{ $item->id }}" aria-label="Avariado: {{ $item->product_name }}">
                                Avariado
                            </label>
                            @error('returnQuantities.'.$item->id) <p class="form-error" id="return-line-{{ $item->id }}-error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </fieldset>
                @error('returnQuantities') <p class="form-error" id="return-quantities-error">{{ $message }}</p> @enderror
                <div class="admin-form-actions">
                    <button type="submit" wire:loading.attr="disabled">Registrar devolução</button>
                </div>
            </form>
        @else
            <p>Nada a fazer neste pedido.</p>
        @endif

        @if ($order->status->canTransitionTo(OrderStatus::Cancelled))
            <div class="boleto-actions">
                <button type="button" class="cart-remove" wire:click="cancel" wire:loading.attr="disabled"
                        wire:confirm="Cancelar o pedido {{ $order->number }}? Os itens voltam ao estoque e o cliente é avisado.{{ $received || $payment?->status->wasReceived() ? ' O valor pago terá de ser devolvido.' : '' }}">Cancelar pedido</button>
            </div>
        @endif
    </section>

    <div class="cart">
        <div class="table-scroll">
        <table class="cart-table">
            <thead>
                <tr>
                    <th scope="col">Produto</th>
                    <th scope="col">Preço</th>
                    <th scope="col">Quantidade</th>
                    <th scope="col">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr wire:key="item-{{ $item->id }}">
                        <td class="order-line">{{ $item->product_name }} <span class="product-sku">{{ $item->sku }}</span></td>
                        <td data-label="Preço">{{ $item->unitPrice()->format() }}</td>
                        <td data-label="Quantidade">{{ $item->quantity }}{{ $item->returned_quantity > 0 ? ' ('.$item->returned_quantity.' devolvida'.($item->returned_quantity > 1 ? 's' : '').')' : '' }}</td>
                        <td data-label="Subtotal">{{ $item->subtotal()->format() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>

        <aside class="cart-summary">
            <h2>Entrega</h2>
            <p>{{ $order->customer_name }}<br>{{ $order->customer_email }}<br>{{ $order->shippingAddress()->format() }}</p>

            <h2>Pagamento</h2>
            @if ($payment)
                <p>
                    {{ $payment->status->label() }}<br>
                    @if ($payment->paid_at)
                        Pago em {{ Order::localTime($payment->paid_at) }}<br>
                    @endif
                    @if ($payment->refunds->count() === 1)
                        @php($refund = $payment->refunds->first())
                        Reembolsado em {{ Order::localTime($refund->created_at) }} ({{ $refund->amount()->format() }}){{ $refund->refundedBy ? ', registrado por '.$refund->refundedBy->name : '' }}<br>
                    @elseif ($payment->refunds->isEmpty() && $payment->refunded_at)
                        {{-- Refunded before amounts were recorded: only the date and the admin are known. --}}
                        Reembolsado em {{ Order::localTime($payment->refunded_at) }}{{ $payment->refundedBy ? ', registrado por '.$payment->refundedBy->name : '' }}<br>
                    @endif
                    <span class="product-sku">{{ $payment->reference }}</span>
                </p>
                {{-- Refunds of the returns of an order returned in parts: each one, then the total. --}}
                @if ($payment->refunds->count() > 1)
                    <h3>Reembolsos</h3>
                    <ol class="order-refunds">
                        @foreach ($payment->refunds as $refund)
                            <li>{{ Order::localTime($refund->created_at) }} · {{ $refund->amount()->format() }}{{ $refund->refundedBy ? ', registrado por '.$refund->refundedBy->name : '' }}</li>
                        @endforeach
                    </ol>
                    <p>Total reembolsado <strong>{{ \App\ValueObjects\Money::fromCents((int) $payment->refunded_cents)->format() }}</strong></p>
                @endif
            @else
                <p>{{ $order->total()->isZero() ? 'Sem cobrança: o cupom cobriu o valor todo.' : 'Cobrança ainda não gerada.' }}</p>
            @endif

            @if ($order->discount_cents > 0)
                <p>Subtotal {{ $order->subtotal()->format() }}</p>
                <p>Desconto{{ $order->coupon_code ? " ({$order->coupon_code})" : '' }} − {{ $order->discount()->format() }}</p>
            @endif
            <p>Total <strong>{{ $order->total()->format() }}</strong></p>
        </aside>
    </div>
</div>
