@extends('site.layouts.app')

@section('title', '| Pedido '.$order->number)

@section('conteudo')
<main class="cart-page">
    @if (session('status'))
        <p class="admin-notice" role="status">{{ session('status') }}</p>
    @endif

    <h1>Pedido {{ $order->number }}</h1>
    <p>
        Feito em {{ $order->placed_at->format('d/m/Y H:i') }} ·
        <span class="order-status is-{{ $order->status->value }}">{{ $order->status->label() }}</span>
    </p>
    @if ($order->payment)
        <p>
            Pagamento: <span class="order-status is-{{ $order->payment->status->value }}">{{ $order->payment->status->label() }}</span>
            <span class="product-sku">{{ $order->payment->reference }}</span>
        </p>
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
                        <td>{{ $item->product_name }} <span class="product-sku">{{ $item->sku }}</span></td>
                        <td>{{ $item->unitPrice()->format() }}</td>
                        <td>{{ $item->quantity }}</td>
                        <td>{{ $item->subtotal()->format() }}</td>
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
