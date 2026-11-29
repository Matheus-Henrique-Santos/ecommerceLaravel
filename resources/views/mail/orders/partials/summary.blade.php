<x-mail::table>
| Produto | Qtd. | Subtotal |
| :------ | :--: | -------: |
@foreach ($order->items as $item)
| {{ str_replace('|', '\|', $item->product_name) }} | {{ $item->quantity }} | {{ $item->subtotal()->format() }} |
@endforeach
</x-mail::table>

**Subtotal:** {{ $order->subtotal()->format() }}<br>
@unless ($order->discount()->isZero())
**Desconto ({{ $order->coupon_code }}):** − {{ $order->discount()->format() }}<br>
@endunless
**Total:** {{ $order->total()->format() }}

**Entrega:** {{ $order->shippingAddress()->format() }}
