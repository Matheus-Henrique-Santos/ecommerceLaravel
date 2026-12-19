<?php

namespace App\Livewire\Checkout;

use App\Cart\CartService;
use App\Coupons\CouponException;
use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Livewire\Forms\CheckoutForm;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\User;
use App\Orders\CheckoutException;
use App\Orders\PlaceOrder;
use App\Orders\ShippingAddress;
use App\Payments\OrderNotPayable;
use App\Payments\PaymentGatewayUnavailable;
use App\Payments\StartPayment;
use App\ValueObjects\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Address form and order summary. The total shown when the page was opened
 * is sent along with the order, so a price change in the meantime is
 * reported instead of silently charging a different amount.
 *
 * Coupons are checked when applied (for immediate feedback) and again by
 * PlaceOrder under lock, which is the check that counts.
 *
 * Each opened page gets a checkout token: submitting it again returns the
 * order already created (no second order, payment or stock movement). A
 * second tab whose cart was already turned into an order is sent to it.
 */
class CheckoutPage extends Component
{
    use ForgetsErrorsOfEditedFields;

    /**
     * How far back an order counts as "the one this cart just became" when a
     * stale tab submits an empty cart.
     */
    private const RECENT_ORDER_MINUTES = 15;

    public CheckoutForm $form;

    #[Locked]
    public int $expectedTotalCents = 0;

    public string $couponCode = '';

    #[Locked]
    public ?string $appliedCoupon = null;

    #[Locked]
    public string $checkoutToken = '';

    public function mount(CartService $cart): void
    {
        $this->checkoutToken = (string) Str::uuid();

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
                $this->checkoutToken,
                $this->form->payerDocument(),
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
            if ($cart->lines()->isEmpty() && ($recent = $this->recentOrder()) !== null) {
                session()->flash('status', "Seu carrinho já foi finalizado no pedido {$recent->number}.");
                $this->redirectRoute('orders.show', $recent);

                return;
            }

            $this->expectedTotalCents = $this->summary($cart)['total']->cents;
            $this->addError('checkout', $e->getMessage());

            return;
        }

        if (! $order->wasRecentlyCreated) {
            session()->flash('status', "O pedido {$order->number} já tinha sido registrado.");
            $this->redirectRoute('orders.show', $order);

            return;
        }

        if ($order->total()->isZero()) {
            session()->flash('status', "Pedido {$order->number} confirmado! O cupom cobriu o valor todo, então não há nada a pagar.");
            $this->redirectRoute('orders.show', $order);

            return;
        }

        try {
            $payment = $startPayment->handle($order);
        } catch (PaymentGatewayUnavailable|OrderNotPayable) {
            // The order (and its stock) is kept; the order page offers to try again.
            session()->flash('status', "Pedido {$order->number} recebido, mas não conseguimos gerar a cobrança agora. Tente de novo pela página do pedido.");
            $this->redirectRoute('orders.show', $order);

            return;
        }

        session()->flash('status', $payment->isBoleto()
            ? "Pedido {$order->number} recebido! Pague o boleto abaixo até o vencimento; assim que o banco confirmar, avisaremos por e-mail."
            : "Pedido {$order->number} recebido! Assim que o pagamento for confirmado, avisaremos por e-mail.");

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
            'requiresDocument' => CheckoutForm::requiresDocument(),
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

    private function recentOrder(): ?Order
    {
        return Order::query()
            ->where('user_id', $this->customer()->id)
            ->where('placed_at', '>=', now()->subMinutes(self::RECENT_ORDER_MINUTES))
            ->latest('placed_at')
            ->latest('id')
            ->first();
    }

    private function customer(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
