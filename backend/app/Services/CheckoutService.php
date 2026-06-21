<?php

namespace App\Services;

use App\Exceptions\IdempotencyConflictException;
use App\Models\Order;
use App\Models\Product;
use App\Support\OrderReferenceGenerator;
use App\Support\RequestHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        private readonly OrderReferenceGenerator $orderReferenceGenerator,
        private readonly RequestHasher $requestHasher,
    ) {
    }

    /**
     * @param  array{customer_name?: ?string, customer_email?: ?string, items: array<int, array{product_id: int, quantity: int}>}  $payload
     * @return array{order: Order, created: bool}
     */
    public function checkout(array $payload, ?string $idempotencyKey = null): array
    {
        $requestHash = $this->requestHasher->hash($payload);

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $existing = Order::query()
                ->with('items')
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                if ($existing->request_hash !== $requestHash) {
                    throw new IdempotencyConflictException();
                }

                return ['order' => $existing, 'created' => false];
            }
        }

        $normalizedItems = $this->normalizeItems($payload['items'] ?? []);
        $this->validateItems($normalizedItems);

        return DB::transaction(function () use ($payload, $idempotencyKey, $requestHash, $normalizedItems) {
            $productIds = array_keys($normalizedItems);
            sort($productIds);

            $products = Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $this->validateProductsExist($normalizedItems, $products);
            $this->validateStock($normalizedItems, $products);

            $lineItems = [];
            $totalCents = 0;

            foreach ($normalizedItems as $productId => $quantity) {
                $product = $products->get($productId);
                $lineTotal = $product->price_cents * $quantity;

                $lineItems[] = [
                    'product_id' => $product->id,
                    'product_name_snapshot' => $product->name,
                    'unit_price_cents_snapshot' => $product->price_cents,
                    'quantity' => $quantity,
                    'line_total_cents' => $lineTotal,
                ];

                $totalCents += $lineTotal;
            }

            $order = Order::query()->create([
                'order_reference' => $this->orderReferenceGenerator->generate(),
                'customer_name' => $payload['customer_name'] ?? null,
                'customer_email' => $payload['customer_email'] ?? null,
                'total_cents' => $totalCents,
                'status' => 'placed',
                'idempotency_key' => $idempotencyKey ?: null,
                'request_hash' => $requestHash,
            ]);

            foreach ($lineItems as $lineItem) {
                $order->items()->create($lineItem);
            }

            foreach ($productIds as $productId) {
                $products->get($productId)->decrement('stock', $normalizedItems[$productId]);
            }

            return [
                'order' => $order->load('items'),
                'created' => true,
            ];
        });
    }

    /**
     * @param  array<int, array{product_id: mixed, quantity: mixed}>  $items
     * @return array<int, int> product_id => quantity
     */
    private function normalizeItems(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $quantity = (int) ($item['quantity'] ?? 0);

            if (! array_key_exists($productId, $normalized)) {
                $normalized[$productId] = 0;
            }

            $normalized[$productId] += $quantity;
        }

        return $normalized;
    }

    /**
     * @param  array<int, int>  $items
     */
    private function validateItems(array $items): void
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => ['Cart cannot be empty.'],
            ]);
        }

        foreach ($items as $productId => $quantity) {
            if ($productId <= 0) {
                throw ValidationException::withMessages([
                    'items' => ['Each item must include a valid product_id.'],
                ]);
            }

            if ($quantity <= 0) {
                throw ValidationException::withMessages([
                    'items' => ['Each item quantity must be greater than zero.'],
                ]);
            }
        }
    }

    /**
     * @param  array<int, int>  $items
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     */
    private function validateProductsExist(array $items, $products): void
    {
        foreach (array_keys($items) as $productId) {
            if (! $products->has($productId)) {
                throw ValidationException::withMessages([
                    'items' => ["Product ID {$productId} is invalid."],
                ]);
            }
        }
    }

    /**
     * @param  array<int, int>  $items
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     */
    private function validateStock(array $items, $products): void
    {
        foreach ($items as $productId => $quantity) {
            $product = $products->get($productId);

            if ($product->stock < $quantity) {
                throw ValidationException::withMessages([
                    'items' => ["Insufficient stock for {$product->name}."],
                ]);
            }
        }
    }
}
