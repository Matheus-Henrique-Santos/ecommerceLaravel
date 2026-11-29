<?php

namespace App\Livewire\Checkout;

use App\Cart\CartService;
use App\Coupons\CouponException;
use App\Livewire\Forms\CheckoutForm;
use App\Models\Coupon;
use App\Models\User;
use App\Orders\CheckoutException;
use App\Orders\PlaceOrder;
use App\Orders\ShippingAddress;
use App\Payments\StartPayment;
use App\ValueObjects\Money;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Address form and order summary. The total shown when the page was opened
 * is sent along with the order, so a price change in the meantime is
 * reported instead of silently charging a different amount.
 *
 * Coupons are checked when applied (for immediate feedback) and again by
 * PlaceOrder under lock, which is the check that counts.
 */
class CheckoutPage extends Component
{
    public CheckoutForm $form;

    #[Locked]
    public int $expectedTotalCents = 0;

    public string $couponCode = '';

    #[Locked]
    public ?string $appliedCoupon = null;

    public function mount(CartService $cart): void
    {
        if ($cart->lines()->isEmpty()) {
            $this->redirectRoute('site.cart');

            return;
        }

        $this->expectedTotalCents = $cart->total()->cents;
    }

    public function applyCoupon(CartService $cart): void
    {
        $this->resetErrorBag('couponCode');

        $code = Coupon::normalizeCode($this->couponCode);

        if ($code === '') {
            $this->addError('couponCode', 'Informe o código do cupom.');

            return;
        }

        try {
            $coupon = Coupon::findRedeemable($code) ?? throw CouponException::notFound();
            $coupon->ensureRedeemableBy($this->customer(), $cart->total());
        } catch (CouponException $e) {
            $this->addError('couponCode', $e->getMessage());

            return;
        }

        $this->appliedCoupon = $coupon->code;
        $this->couponCode = '';
        $this->expectedTotalCents = $this->summary($cart)['total']->cents;
    }

    public function removeCoupon(CartService $cart): void
    {
        $this->appliedCoupon = null;
        $this->resetErrorBag('couponCode');
        $this->expectedTotalCents = $this->summary($cart)['total']->cents;
    }

    public function placeOrder(PlaceOrder $placeOrder, StartPayment $startPayment, CartService $cart): void
    {
        $this->resetErrorBag(['checkout', 'couponCode']);

        $address = $this->form->toAddress();

        try {
            $order = $placeOrder->handle(
                $this->customer(),
                $address,
                Money::fromCents($this->expectedTotalCents),
                $this->appliedCoupon,
            );
        } catch (CouponException $e) {
            // The coupon stopped being valid (expired, limit reached, cart
            // below the minimum): drop it and let the customer review the
            // new total before confirming again.
            $this->appliedCoupon = null;
            $this->expectedTotalCents = $this->summary($cart)['total']->cents;
            $this->addError('couponCode', $e->getMessage());

            return;
        } catch (CheckoutException $e) {
            $this->expectedTotalCents = $this->summary($cart)['total']->cents;
            $this->addError('checkout', $e->getMessage());

            return;
        }

        $startPayment->handle($order);

        session()->flash('status', "Pedido {$order->number} recebido! Assim que o pagamento for confirmado, avisaremos por e-mail.");

        $this->redirectRoute('orders.show', $order);
    }

    public function render(): View
    {
        $cart = app(CartService::class);

        return view('livewire.checkout.checkout-page', [
            'lines' => $cart->lines(),
            ...$this->summary($cart),
            'customer' => $this->customer(),
            'states' => ShippingAddress::STATES,
        ]);
    }

    /**
     * Totals for display. Eligibility is not re-checked here: if the coupon
     * no longer applies, placing the order reports why.
     *
     * @return array{subtotal: Money, discount: Money, total: Money, coupon: ?Coupon}
     */
    private function summary(CartService $cart): array
    {
        $subtotal = $cart->total();
        $coupon = $this->appliedCoupon === null ? null : Coupon::findRedeemable($this->appliedCoupon);
        $discount = $coupon?->discountFor($subtotal) ?? Money::zero();

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => $subtotal->subtract($discount),
            'coupon' => $coupon,
        ];
    }

    private function customer(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
