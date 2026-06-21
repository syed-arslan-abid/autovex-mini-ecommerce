<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_checkout_creates_order_items_total_and_reduces_stock(): void
    {
        $mouse = Product::factory()->create([
            'name' => 'Wireless Mouse',
            'price_cents' => 2500,
            'stock' => 10,
        ]);

        $keyboard = Product::factory()->create([
            'name' => 'Mechanical Keyboard',
            'price_cents' => 9000,
            'stock' => 5,
        ]);

        $payload = [
            'customer_name' => 'Jane Doe',
            'customer_email' => 'jane@example.com',
            'items' => [
                ['product_id' => $mouse->id, 'quantity' => 2],
                ['product_id' => $keyboard->id, 'quantity' => 1],
            ],
        ];

        $response = $this->postJson('/api/orders', $payload, [
            'Idempotency-Key' => 'checkout-success-1',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total_cents', 14000)
            ->assertJsonPath('data.status', 'placed')
            ->assertJsonCount(2, 'data.items');

        $this->assertDatabaseHas('orders', [
            'customer_email' => 'jane@example.com',
            'total_cents' => 14000,
            'idempotency_key' => 'checkout-success-1',
        ]);

        $this->assertDatabaseHas('order_items', [
            'product_id' => $mouse->id,
            'product_name_snapshot' => 'Wireless Mouse',
            'unit_price_cents_snapshot' => 2500,
            'quantity' => 2,
            'line_total_cents' => 5000,
        ]);

        $this->assertDatabaseHas('order_items', [
            'product_id' => $keyboard->id,
            'quantity' => 1,
            'line_total_cents' => 9000,
        ]);

        $this->assertSame(8, $mouse->fresh()->stock);
        $this->assertSame(4, $keyboard->fresh()->stock);
        $this->assertSame(1, Order::query()->count());
    }

    public function test_checkout_fails_when_quantity_exceeds_stock(): void
    {
        $product = Product::factory()->create([
            'name' => 'USB-C Hub',
            'price_cents' => 4500,
            'stock' => 2,
        ]);

        $response = $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);

        $this->assertSame(2, $product->fresh()->stock);
        $this->assertSame(0, Order::query()->count());
        $this->assertDatabaseCount('order_items', 0);
    }

    public function test_duplicate_checkout_with_same_idempotency_key_returns_existing_order(): void
    {
        $product = Product::factory()->create([
            'price_cents' => 1000,
            'stock' => 10,
        ]);

        $payload = [
            'customer_name' => 'Alex',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ];

        $first = $this->postJson('/api/orders', $payload, [
            'Idempotency-Key' => 'dup-key-1',
        ])->assertCreated();

        $second = $this->postJson('/api/orders', $payload, [
            'Idempotency-Key' => 'dup-key-1',
        ])->assertOk();

        $this->assertSame(
            $first->json('data.order_reference'),
            $second->json('data.order_reference'),
        );

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(9, $product->fresh()->stock);
    }

    public function test_same_idempotency_key_with_different_request_returns_conflict(): void
    {
        $firstProduct = Product::factory()->create([
            'price_cents' => 1000,
            'stock' => 10,
        ]);

        $secondProduct = Product::factory()->create([
            'price_cents' => 2000,
            'stock' => 10,
        ]);

        $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $firstProduct->id, 'quantity' => 1],
            ],
        ], [
            'Idempotency-Key' => 'conflict-key-1',
        ])->assertCreated();

        $response = $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $secondProduct->id, 'quantity' => 1],
            ],
        ], [
            'Idempotency-Key' => 'conflict-key-1',
        ]);

        $response->assertConflict()
            ->assertJson([
                'message' => 'Idempotency key was already used with a different request body.',
            ]);

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(9, $firstProduct->fresh()->stock);
        $this->assertSame(10, $secondProduct->fresh()->stock);
    }
}
