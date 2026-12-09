<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Order extends Model
{
    /** Internal fulfilment statuses (Bizmation exposes no status API, so these are managed here). */
    public const STATUSES = [
        'pending' => 'Pending',
        'processing' => 'Processing',
        'confirmed' => 'Confirmed',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'failed' => 'Failed',
    ];

    public const SYNC_STATUSES = ['pending', 'syncing', 'synced', 'failed', 'uncertain', 'disabled'];

    protected $guarded = ['id'];

    protected $hidden = ['idempotency_key'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'delivery_charge' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
            'utm' => 'array',
            'marketing_consent' => 'boolean',
            'purchase_browser_rendered_at' => 'datetime',
            'bizmation_synced_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_token';
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function trackingEvents(): HasMany
    {
        return $this->hasMany(TrackingEvent::class);
    }

    public function bizmationLogs(): MorphMany
    {
        return $this->morphMany(BizmationLog::class, 'loggable')->latest('id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
