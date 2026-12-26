<?php

namespace App\Http\Controllers\Admin;

use App\Calendar\BusinessDays;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\ValueObjects\Money;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'toShip' => Order::query()->where('status', OrderStatus::Paid)->count(),
            'refundsPending' => Order::query()->refundPending()->count(),
            'receivedThisMonth' => $this->receivedThisMonth(),
            'products' => Product::query()->count(),
            'activeProducts' => Product::query()->where('is_active', true)->count(),
            'outOfStock' => Product::query()->where('stock', 0)->count(),
            'categories' => Category::query()->count(),
        ]);
    }

    /**
     * Payments approved since the first day of the month in Brasília, without
     * the ones of cancelled or returned orders (that money goes back to the customer).
     */
    private function receivedThisMonth(): Money
    {
        $monthStart = now(BusinessDays::TIMEZONE)->startOfMonth()->setTimezone((string) config('app.timezone'));

        return Money::fromCents((int) Payment::query()
            ->where('status', PaymentStatus::Approved)
            ->where('paid_at', '>=', $monthStart)
            ->whereHas('order', fn ($order) => $order->whereNotIn('status', OrderStatus::undone()))
            ->sum('amount_cents'));
    }
}
