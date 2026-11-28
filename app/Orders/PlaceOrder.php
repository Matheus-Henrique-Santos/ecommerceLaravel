<?php

namespace App\Orders;

use App\Cart\CartLine;
use App\Cart\CartService;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\ValueObjects\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns the current cart into an order.
 *
 * Everything happens in one transaction: the products are locked
 * (SELECT ... FOR UPDATE), availability and stock are checked against the
 * locked rows, stock is decremented and the order is written with a snapshot
 * of each price. Two customers buying the last unit at the same time are
 * serialized by the lock, so stock can never go negative.
 */
final class PlaceOrder
{
    public function __construct(private readonly CartService $cart) {}

    /**
     * When given, `$expectedTotal` is the total the customer confirmed; the
     * order is refused if prices changed in the meantime.
     *
     * @throws CheckoutException
     */
    public function handle(User $customer, ShippingAddress $address, ?Money $expectedTotal = null): Order
    {
        /** @var Collection<int, CartLine> $lines */
        $lines = $this->cart->lines()->keyBy(fn (CartLine $line) => $line->product->id);

        if ($lines->isEmpty()) {
            throw CheckoutException::emptyCart();
        }

        $order = DB::transaction(function () use ($customer, $address, $expectedTotal, $lines): Order {
            $products = $this->lockProducts($lines->keys()->all());

            $items = $lines->map(function (CartLine $line) use ($products): array {
                $product = $products->get($line->product->id)
                    ?? throw CheckoutException::unavailable($line->product->name);

                if (! $product->isInStock($line->quantity)) {
                    throw CheckoutException::insufficientStock($product);
                }

                $unitPrice = $product->unitPrice();

                return [
                    'product' => $product,
                    'attributes' => [
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'sku' => $product->sku,
                        'unit_price_cents' => $unitPrice->cents,
                        'quantity' => $line->quantity,
                        'subtotal_cents' => $unitPrice->multiply($line->quantity)->cents,
                    ],
                ];
            });

            $subtotal = Money::fromCents((int) $items->sum('attributes.subtotal_cents'));

            if ($expectedTotal !== null && ! $expectedTotal->equals($subtotal)) {
                throw CheckoutException::totalChanged();
            }

            foreach ($items as $item) {
                $item['product']->decrement('stock', $item['attributes']['quantity']);
            }

            $order = new Order;
            $order->forceFill([
                'number' => Order::generateNumber(),
                'user_id' => $customer->id,
                'status' => OrderStatus::Pending,
                'subtotal_cents' => $subtotal->cents,
                'total_cents' => $subtotal->cents,
                'customer_name' => $customer->name,
                'customer_email' => $customer->email,
                'placed_at' => now(),
                ...$address->toOrderAttributes(),
            ])->save();

            $order->items()->createMany($items->pluck('attributes')->all());

            return $order;
        });

        $this->cart->clear();

        return $order->load('items');
    }

    /**
     * Locks the purchasable products in primary key order, so concurrent
     * checkouts that share products wait on each other instead of deadlocking.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Product>
     */
    private function lockProducts(array $ids): Collection
    {
        return Product::query()
            ->active()
            ->whereKey($ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id')
            ->toBase();
    }
}
