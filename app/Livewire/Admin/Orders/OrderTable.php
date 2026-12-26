<?php

namespace App\Livewire\Admin\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Back-office order list: search by number or customer and filter by status
 * or by refund still to be made.
 */
class OrderTable extends Component
{
    use WithPagination;

    public const PER_PAGE = 20;

    /** Filter that is not an order status: cancelled or returned orders with money to give back. */
    public const REFUND_PENDING = 'reembolso';

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    #[Url(as: 'situacao', except: '')]
    public string $status = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Order::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        Gate::authorize('viewAny', Order::class);

        return view('livewire.admin.orders.order-table', [
            'orders' => $this->orders(),
            'statuses' => OrderStatus::cases(),
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, Order>
     */
    private function orders(): LengthAwarePaginator
    {
        $status = OrderStatus::tryFrom($this->status);

        return Order::query()
            ->with('payment')
            ->search($this->search)
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($this->status === self::REFUND_PENDING, fn ($query) => $query->refundPending())
            ->latest('placed_at')
            ->latest('id')
            ->paginate(self::PER_PAGE);
    }
}
