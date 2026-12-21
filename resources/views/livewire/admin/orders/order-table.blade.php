<section class="admin-orders">
    <div class="admin-toolbar">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Buscar por número, nome ou e-mail" aria-label="Buscar pedidos">

        <select wire:model.live="status" aria-label="Filtrar por situação">
            <option value="">Todas as situações</option>
            @foreach ($statuses as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
            <option value="{{ \App\Livewire\Admin\Orders\OrderTable::REFUND_PENDING }}">Reembolso pendente</option>
        </select>
    </div>

    <p role="status">{{ match (true) {
        $orders->total() === 0 => 'Nenhum pedido encontrado.',
        $orders->total() === 1 => '1 pedido encontrado.',
        default => "{$orders->total()} pedidos encontrados.",
    } }}</p>

    @if ($orders->isNotEmpty())
        <div class="table-scroll">
        <table class="cart-table">
            <thead>
                <tr>
                    <th scope="col">Pedido</th>
                    <th scope="col">Data</th>
                    <th scope="col">Cliente</th>
                    <th scope="col">Total</th>
                    <th scope="col">Situação</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($orders as $order)
                    <tr wire:key="admin-order-{{ $order->id }}">
                        <td class="order-line"><a href="{{ route('admin.orders.show', $order) }}">{{ $order->number }}</a></td>
                        <td data-label="Data">{{ $order->placedAtLabel() }}</td>
                        <td data-label="Cliente">{{ $order->customer_name }}</td>
                        <td data-label="Total">{{ $order->total()->format() }}</td>
                        <td data-label="Situação">
                            <span class="order-situation">
                                <span class="order-status is-{{ $order->status->value }}">{{ $order->status->label() }}</span>
                                @if ($order->isRefundPending())
                                    <span class="order-status is-paid_after_cancellation">Reembolso pendente</span>
                                @endif
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    @endif

    {{ $orders->links('pagination.store') }}
</section>
