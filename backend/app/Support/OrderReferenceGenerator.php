<?php

namespace App\Support;

use Illuminate\Support\Str;

class OrderReferenceGenerator
{
    private const CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function generate(): string
    {
        $date = now()->format('Ymd');
        $suffix = '';

        for ($i = 0; $i < 4; $i++) {
            $suffix .= self::CHARS[random_int(0, strlen(self::CHARS) - 1)];
        }

        return "ORD-{$date}-{$suffix}";
    }
}
