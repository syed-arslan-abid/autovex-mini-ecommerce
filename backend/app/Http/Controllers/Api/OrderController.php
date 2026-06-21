<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\IdempotencyConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function __construct(
        private readonly CheckoutService $checkoutService,
    ) {
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        try {
            $result = $this->checkoutService->checkout(
                $request->validated(),
                $request->header('Idempotency-Key'),
            );
        } catch (IdempotencyConflictException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 409);
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $order = $result['order'];

        return response()->json([
            'message' => $result['created']
                ? 'Order placed successfully.'
                : 'Order already processed.',
            'data' => [
                'id' => $order->id,
                'order_reference' => $order->order_reference,
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'total_cents' => $order->total_cents,
                'status' => $order->status,
                'items' => $order->items->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name_snapshot,
                    'unit_price_cents' => $item->unit_price_cents_snapshot,
                    'quantity' => $item->quantity,
                    'line_total_cents' => $item->line_total_cents,
                ]),
                'created_at' => $order->created_at?->toIso8601String(),
            ],
        ], $result['created'] ? 201 : 200);
    }
}
