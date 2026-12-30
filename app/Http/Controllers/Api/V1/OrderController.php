<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\OrderResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The authenticated customer's orders. Lookups are scoped to the token
 * owner, so someone else's order answers 404 (not 403) and its existence is
 * never confirmed.
 */
class OrderController extends Controller
{
    public const PER_PAGE = 10;

    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = $request->user()
            ->orders()
            ->withCount('items')
            ->with('payment.refunds')
            ->latest('placed_at')
            ->latest('id')
            ->paginate(self::PER_PAGE);

        return OrderResource::collection($orders);
    }

    public function show(Request $request, string $number): OrderResource
    {
        $order = $request->user()
            ->orders()
            ->with(['items', 'payment.refunds'])
            ->where('number', $number)
            ->firstOrFail();

        return new OrderResource($order);
    }
}
