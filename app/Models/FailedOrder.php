<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class FailedOrder extends Model
{
    public const REASONS = [
        'abandoned' => 'Abandoned checkout',
        'out_of_stock' => 'Out of stock',
        'invalid_package' => 'Invalid product/package',
        'server_error' => 'Server error',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'delivery_charge' => 'decimal:2',
            'total' => 'decimal:2',
            'utm' => 'array',
            'bizmation_synced_at' => 'datetime',
        ];
    }

    public function convertedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'converted_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function bizmationLogs(): MorphMany
    {
        return $this->morphMany(BizmationLog::class, 'loggable')->latest('id');
    }
}
