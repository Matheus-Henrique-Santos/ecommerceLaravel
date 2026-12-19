<?php

namespace App\Orders;

use App\Cart\CartLine;
use App\Cart\CartService;
use App\Coupons\CouponException;
use App\Enums\OrderStatus;
use App\Events\OrderPaid;
use App\Events\OrderPlaced;
use App\Models\Coupon;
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
 *
 * A coupon, when given, is locked after the products (the same order
 * CancelOrder uses) and re-validated against the locked subtotal, so its
 * usage limit holds under concurrency too.
 *
 * OrderPlaced is raised from inside the transaction but only delivered
 * once it commits, so a failed checkout never sends a confirmation.
 *
 * When the coupon covers the whole order there is nothing to charge (and no
 * provider takes a charge of zero), so the order is born paid, without a
 * payment.
 *
 * Checkouts of the same customer are serialized by locking their user row
 * first; the cart is read and emptied inside that lock. A checkout token
 * (one per opened checkout page) makes a repeated submission return the
 * order it already created, so a double click or a second tab can never
 * place the cart twice nor take the stock twice.
 */
final class PlaceOrder
{
    public function __construct(private readonly CartService $cart) {}

    /**
     * When given, `$expectedTotal` is the total (after discount) the customer
     * confirmed; the order is refused if it changed in the meantime.
     *
     * When `$checkoutToken` was already used by this customer, the existing
     * order is returned untouched (its `wasRecentlyCreated` is false).
     *
     * `$customerDocument` is the payer's CPF/CNPJ (without mask), collected
     * only when the payment gateway needs it.
     *
     * @throws CheckoutException
     * @throws CouponException
     */
    public function handle(
        User $customer,
        ShippingAddress $address,
        ?Money $expectedTotal = null,
        ?string $couponCode = null,
        ?string $checkoutToken = null,
        ?string $customerDocument = null,
    ): Order {
        $order = DB::transaction(function () use ($customer, $address, $expectedTotal, $couponCode, $checkoutToken, $customerDocument): Order {
            User::query()->whereKey($customer->id)->lockForUpdate()->first();

            if ($checkoutToken !== null) {
                $existing = Order::query()
                    ->where('user_id', $customer->id)
                    ->where('checkout_token', $checkoutToken)
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            /** @var Collection<int, CartLine> $lines */
            $lines = $this->cart->lines()->keyBy(fn (CartLine $line) => $line->product->id);

            if ($lines->isEmpty()) {
                throw CheckoutException::emptyCart();
            }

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

            $coupon = $couponCode === null ? null : $this->lockCoupon($couponCode);
            $discount = Money::zero();

            if ($coupon !== null) {
                $coupon->ensureRedeemableBy($customer, $subtotal);
                $discount = $coupon->discountFor($subtotal);
            }

            $total = $subtotal->subtract($discount);

            if ($expectedTotal !== null && ! $expectedTotal->equals($total)) {
                throw CheckoutException::totalChanged();
            }

            $coupon?->registerUse();

            foreach ($items as $item) {
                $item['product']->decrement('stock', $item['attributes']['quantity']);
            }

            $order = new Order;
            $order->forceFill([
                'number' => Order::generateNumber(),
                'checkout_token' => $checkoutToken,
                'user_id' => $customer->id,
                'status' => OrderStatus::Pending,
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'subtotal_cents' => $subtotal->cents,
                'discount_cents' => $discount->cents,
                'total_cents' => $total->cents,
                'customer_name' => $customer->name,
                'customer_email' => $customer->email,
                'customer_document' => $customerDocument,
                'placed_at' => now(),
                ...$address->toOrderAttributes(),
            ])->save();

            $order->items()->createMany($items->pluck('attributes')->all());

            OrderPlaced::dispatch($order);

            if ($total->isZero()) {
                $order->transitionTo(OrderStatus::Paid);
                OrderPaid::dispatch($order);
            }

            $this->cart->clear();

            return $order;
        });

        return $order->load('items');
    }

    /**
     * @throws CouponException
     */
    private function lockCoupon(string $code): Coupon
    {
        return Coupon::query()->activeCode($code)->lockForUpdate()->first()
            ?? throw CouponException::notFound();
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
