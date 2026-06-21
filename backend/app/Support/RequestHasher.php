<?php

namespace App\Support;

class RequestHasher
{
    public function hash(array $payload): string
    {
        $normalized = $this->normalize($payload);

        return hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR));
    }

    private function normalize(array $payload): array
    {
        $items = collect($payload['items'] ?? [])
            ->groupBy(fn (array $item) => (int) $item['product_id'])
            ->map(fn ($group, $productId) => [
                'product_id' => (int) $productId,
                'quantity' => $group->sum(fn (array $item) => (int) $item['quantity']),
            ])
            ->sortBy('product_id')
            ->values()
            ->all();

        return [
            'customer_name' => $payload['customer_name'] ?? null,
            'customer_email' => $payload['customer_email'] ?? null,
            'items' => $items,
        ];
    }
}
