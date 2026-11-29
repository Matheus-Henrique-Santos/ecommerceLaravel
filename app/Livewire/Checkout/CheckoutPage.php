<?php

namespace App\Livewire\Checkout;

use App\Cart\CartService;
use App\Livewire\Forms\CheckoutForm;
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
 */
class CheckoutPage extends Component
{
    public CheckoutForm $form;

    #[Locked]
    public int $expectedTotalCents = 0;

    public function mount(CartService $cart): void
    {
        if ($cart->lines()->isEmpty()) {
            $this->redirectRoute('site.cart');

            return;
        }

        $this->expectedTotalCents = $cart->total()->cents;
    }

    public function placeOrder(PlaceOrder $placeOrder, StartPayment $startPayment, CartService $cart): void
    {
        $this->resetErrorBag('checkout');

        $address = $this->form->toAddress();

        try {
            $order = $placeOrder->handle(
                $this->customer(),
                $address,
                Money::fromCents($this->expectedTotalCents),
            );
        } catch (CheckoutException $e) {
            $this->expectedTotalCents = $cart->total()->cents;
            $this->addError('checkout', $e->getMessage());

            return;
        }

        $startPayment->handle($order);

        session()->flash('status', "Pedido {$order->number} recebido! Assim que o pagamento for confirmado, avisaremos por e-mail.");

        $this->redirectRoute('orders.show', $order);
    }

    public function render(): View
    {
        $lines = app(CartService::class)->lines();

        return view('livewire.checkout.checkout-page', [
            'lines' => $lines,
            'total' => CartService::sum($lines),
            'customer' => $this->customer(),
            'states' => ShippingAddress::STATES,
        ]);
    }

    private function customer(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
