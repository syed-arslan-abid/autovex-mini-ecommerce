<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            [
                'name' => 'Wireless Mouse',
                'description' => 'Compact ergonomic mouse with long battery life.',
                'price_cents' => 2499,
                'stock' => 25,
            ],
            [
                'name' => 'Mechanical Keyboard',
                'description' => 'Tenkeyless keyboard with tactile switches.',
                'price_cents' => 8999,
                'stock' => 12,
            ],
            [
                'name' => 'USB-C Hub',
                'description' => '7-in-1 adapter with HDMI and SD card reader.',
                'price_cents' => 4599,
                'stock' => 18,
            ],
            [
                'name' => 'Laptop Stand',
                'description' => 'Aluminum stand with adjustable height.',
                'price_cents' => 3299,
                'stock' => 30,
            ],
            [
                'name' => 'Noise-Cancelling Headphones',
                'description' => 'Over-ear headphones with 30-hour battery.',
                'price_cents' => 14999,
                'stock' => 8,
            ],
        ];

        foreach ($products as $product) {
            Product::query()->updateOrCreate(
                ['name' => $product['name']],
                $product,
            );
        }
    }
}
