<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * "Meus pedidos": the customer's order history and order details.
 * Access to a single order is authorized on the route (OrderPolicy).
 */
class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $orders = $request->user()
            ->orders()
            ->withCount('items')
            ->latest('placed_at')
            ->latest('id')
            ->paginate(10);

        return view('site.orders.index', ['orders' => $orders]);
    }

    public function show(Order $order): View
    {
        return view('site.orders.show', ['order' => $order->load([
            'items',
            'payment.refunds',
            'returns' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
            'returns.items' => fn ($query) => $query->orderBy('id'),
            'returns.items.orderItem',
        ])]);
    }
}
