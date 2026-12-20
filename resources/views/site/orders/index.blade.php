@extends('site.layouts.app')

@section('title', '| Meus pedidos')

@section('conteudo')
<main class="cart-page">
    <h1>Meus pedidos</h1>

    @if ($orders->isEmpty())
        <p>Você ainda não fez nenhum pedido.</p>
        <a class="admin-button" href="{{ route('site.shop') }}">Ir para a loja</a>
    @else
        <div class="table-scroll">
        <table class="cart-table">
            <thead>
                <tr>
                    <th scope="col">Pedido</th>
                    <th scope="col">Data</th>
                    <th scope="col">Itens</th>
                    <th scope="col">Total</th>
                    <th scope="col">Situação</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($orders as $order)
                    <tr>
                        <td class="order-line"><a href="{{ route('orders.show', $order) }}">{{ $order->number }}</a></td>
                        <td data-label="Data">{{ $order->placedAtLabel() }}</td>
                        <td data-label="Itens">{{ $order->items_count }}</td>
                        <td data-label="Total">{{ $order->total()->format() }}</td>
                        <td data-label="Situação"><span class="order-status is-{{ $order->status->value }}">{{ $order->status->label() }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>

        {{ $orders->links('pagination.store') }}
    @endif

    <p><a href="{{ route('account.password.edit') }}">Trocar senha</a></p>
</main>
@endsection
