<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Payments\BoletoApiGateway;
use App\Payments\OrderNotPayable;
use App\Payments\PaymentGateway;
use App\Payments\PaymentGatewayUnavailable;
use App\Payments\StartPayment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Payment actions on the customer's own order (authorized on the route by
 * OrderPolicy): opening the charge again when the provider was down at
 * checkout, and downloading the boleto.
 */
class OrderPaymentController extends Controller
{
    public function store(Order $order, StartPayment $startPayment): RedirectResponse
    {
        if ($order->status !== OrderStatus::Pending) {
            return to_route('orders.show', $order)->with('status', 'Este pedido não está mais aguardando pagamento.');
        }

        try {
            $startPayment->handle($order);
        } catch (OrderNotPayable) {
            // It expired between the page load and the click.
            return to_route('orders.show', $order)->with('status', 'Este pedido não está mais aguardando pagamento.');
        } catch (PaymentGatewayUnavailable) {
            return to_route('orders.show', $order)->with('status', 'Ainda não conseguimos gerar a cobrança. Tente de novo em alguns minutos.');
        }

        return to_route('orders.show', $order)->with('status', 'Cobrança gerada.');
    }

    public function boleto(Order $order, PaymentGateway $gateway): Response
    {
        $payment = $order->payment;

        // A cancelled order's boleto must not be paid, so it is not offered anymore.
        if ($payment === null || ! $payment->isBoleto() || $order->status === OrderStatus::Cancelled
            || ! $gateway instanceof BoletoApiGateway) {
            abort(404);
        }

        try {
            $pdf = $gateway->pdf($payment);
        } catch (PaymentGatewayUnavailable) {
            abort(503, 'O boleto não pôde ser gerado agora. Tente de novo em alguns minutos.');
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="boleto-pedido-'.$order->number.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
