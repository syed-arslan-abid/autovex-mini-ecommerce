<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_reference',
        'customer_name',
        'customer_email',
        'total_cents',
        'status',
        'idempotency_key',
        'request_hash',
    ];

    protected $casts = [
        'total_cents' => 'integer',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
