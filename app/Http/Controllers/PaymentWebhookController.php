<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessPaymentWebhook;
use App\Models\PaymentWebhookEvent;
use App\Payments\IgnoredWebhook;
use App\Payments\InvalidWebhookPayload;
use App\Payments\InvalidWebhookSignature;
use App\Payments\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives gateway notifications: verifies the signature, stores the event
 * once (unique gateway + event id) and hands it to the queue. Duplicates are
 * acknowledged with 202 too, so the provider stops retrying.
 *
 * A redelivered event that was never processed (its job exhausted the
 * retries, or the queue lost it) is queued again: the handler locks the
 * event and skips it once processed, so this cannot apply it twice.
 */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentGateway $gateway): JsonResponse
    {
        try {
            $notification = $gateway->parseWebhook($request);
        } catch (InvalidWebhookSignature $e) {
            return response()->json(['message' => $e->getMessage()], 401);
        } catch (InvalidWebhookPayload $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        } catch (IgnoredWebhook) {
            return response()->json(['received' => true, 'ignored' => true], 202);
        }

        $event = PaymentWebhookEvent::record($gateway->name(), $notification);

        if (! $event->isProcessed()) {
            ProcessPaymentWebhook::dispatch($event);
        }

        return response()->json([
            'received' => true,
            'duplicate' => ! $event->wasRecentlyCreated,
        ], 202);
    }
}
