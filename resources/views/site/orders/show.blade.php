@extends('site.layouts.app')

@section('title', '| Pedido '.$order->number)

@section('conteudo')
<main class="cart-page">
    @if (session('status'))
        <p class="admin-notice" role="status">{{ session('status') }}</p>
    @endif

    <h1>Pedido {{ $order->number }}</h1>
    <p>
        Feito em {{ $order->placedAtLabel() }} ·
        <span class="order-status is-{{ $order->status->value }}">{{ $order->status->label() }}</span>
    </p>
    @if ($order->shipped_at)
        <p>
            Enviado em {{ \App\Models\Order::localTime($order->shipped_at) }}{{ $order->delivered_at ? ' · Entregue em '.\App\Models\Order::localTime($order->delivered_at) : '' }}{{ $order->returned_at ? ' · Devolvido em '.\App\Models\Order::localTime($order->returned_at) : '' }}
            @if ($order->tracking_code)
                <br>Código de rastreio: <strong>{{ $order->tracking_code }}</strong>
            @endif
        </p>
    @endif
    @if ($order->status === \App\Enums\OrderStatus::PartiallyReturned)
        <p>Parte dos itens voltou para a loja: {{ \App\ValueObjects\Money::fromCents($order->returned_cents)->format() }} em itens devolvidos.</p>
    @endif
    @if ($order->isRefundPending())
        <p>{{ $order->status === \App\Enums\OrderStatus::PartiallyReturned || $order->returns->count() > 1 ? 'O valor dos itens devolvidos ('.$order->refundDue()->format().') será devolvido.' : 'O valor pago será devolvido.' }} Entraremos em contato por e-mail.</p>
    @endif
    {{-- A single return of the whole order says it all above; returns in parts are listed, with what was refunded. --}}
    @if ($order->returns->count() > 1 || $order->status === \App\Enums\OrderStatus::PartiallyReturned)
        @php($unitsLeft = $order->items->sum(fn ($item) => $item->quantity - $item->returned_quantity))
        <section class="order-returns" aria-labelledby="returns-title">
            <h2 id="returns-title">Devoluções</h2>
            <ol>
                @foreach ($order->returns as $return)
                    <li>
                        <strong>{{ \App\Models\Order::localTime($return->created_at) }}</strong> · {{ $return->refund()->format() }} em itens
                        <ul>
                            @foreach ($return->items as $line)
                                <li>{{ $line->quantity }} × {{ $line->orderItem->product_name }}</li>
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ol>
            @if ($unitsLeft > 0)
                <p>Ainda com você: {{ $unitsLeft }} {{ $unitsLeft > 1 ? 'unidades' : 'unidade' }}.</p>
            @endif
            @if ((int) $order->payment?->refunded_cents > 0)
                <p>Já reembolsado: <strong>{{ \App\ValueObjects\Money::fromCents((int) $order->payment->refunded_cents)->format() }}</strong>{{ $order->payment->refunded_at ? ' (último em '.\App\Models\Order::localTime($order->payment->refunded_at).')' : '' }}.</p>
            @endif
        </section>
    @endif
    @if ($order->payment)
        <p>
            @php($paymentStatus = $order->customerPaymentStatus())
            Pagamento: <span class="order-status is-{{ $paymentStatus['tone'] }}">{{ $paymentStatus['label'] }}</span>
            <span class="product-sku">{{ $order->payment->reference }}</span>
        </p>

        @if ($order->payment->isBoleto() && $order->payment->status === \App\Enums\PaymentStatus::Pending && $order->status === \App\Enums\OrderStatus::Pending)
            @php($boleto = $order->payment->details ?? [])
            <section class="boleto-box" aria-labelledby="boleto-title">
                <h2 id="boleto-title">Boleto</h2>
                @if (! empty($boleto['due_date']))
                    <p>Vencimento: <strong>{{ \Illuminate\Support\Carbon::parse($boleto['due_date'])->format('d/m/Y') }}</strong> · Valor: <strong>{{ $order->payment->amount()->format() }}</strong></p>
                @endif
                @if (! empty($boleto['digitable_line']))
                    <label for="boleto-line">Linha digitável</label>
                    <div class="boleto-line">
                        <input id="boleto-line" type="text" readonly value="{{ $boleto['digitable_line'] }}" onfocus="this.select()">
                        <button type="button" data-copy="boleto-line"
                                onclick="navigator.clipboard.writeText(document.getElementById('boleto-line').value).then(() => { this.textContent = 'Copiada!'; })">Copiar</button>
                    </div>
                @endif
                <div class="boleto-actions">
                    <a href="{{ route('orders.boleto', $order) }}" target="_blank" rel="noopener">Baixar boleto (PDF)</a>
                </div>
                <p class="form-hint">A confirmação do banco pode levar até 3 dias úteis depois do pagamento.</p>
            </section>
        @endif
    @elseif ($order->status === \App\Enums\OrderStatus::Pending)
        <section class="boleto-box" aria-labelledby="payment-retry-title">
            <h2 id="payment-retry-title">Cobrança pendente</h2>
            <p>Não conseguimos gerar a cobrança deste pedido. O pedido fica reservado por pouco tempo.</p>
            <form method="POST" action="{{ route('orders.payment.store', $order) }}" class="boleto-actions">
                @csrf
                <button type="submit">Gerar cobrança</button>
            </form>
        </section>
    @endif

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
                    <tr>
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
            <p>{{ $order->customer_name }}<br>{{ $order->shippingAddress()->format() }}</p>
            @if ($order->discount_cents > 0)
                <p>Subtotal {{ $order->subtotal()->format() }}</p>
                <p>Desconto{{ $order->coupon_code ? " ({$order->coupon_code})" : '' }} − {{ $order->discount()->format() }}</p>
            @endif
            <p>Total <strong>{{ $order->total()->format() }}</strong></p>
        </aside>
    </div>

    <p><a href="{{ route('orders.index') }}">Ver todos os pedidos</a></p>
</main>
@endsection
