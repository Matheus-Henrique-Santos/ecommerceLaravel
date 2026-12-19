<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Contracts\View\View;

/**
 * Back-office order pages. The list and the actions are Livewire components
 * (App\Livewire\Admin\Orders).
 */
class OrderController extends Controller
{
    public function index(): View
    {
        return view('admin.orders.index');
    }

    public function show(Order $order): View
    {
        return view('admin.orders.show', ['order' => $order]);
    }
}
