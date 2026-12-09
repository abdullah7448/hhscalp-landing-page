<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The product sold on the landing page. Prices here are what the server charges. */
class Product extends Model
{
    protected $fillable = [
        'category_id', 'name', 'slug', 'sku', 'short_description', 'description',
        'regular_price', 'sale_price', 'track_stock', 'stock', 'max_quantity',
        'main_image', 'bizmation_title', 'meta_title', 'meta_description', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'regular_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'track_stock' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(ProductPackage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function activePackages(): HasMany
    {
        return $this->packages()->where('is_active', true);
    }

    public function price(): float
    {
        return (float) ($this->sale_price ?? $this->regular_price);
    }

    public function imageUrl(): ?string
    {
        if (! $this->main_image) {
            return null;
        }

        return str_starts_with($this->main_image, 'http') ? $this->main_image : asset(ltrim($this->main_image, '/'));
    }

    public function inStock(int $units = 1): bool
    {
        return ! $this->track_stock || $this->stock >= $units;
    }

    /** Identifier used in Meta content_ids. */
    public function contentId(): string
    {
        return $this->sku ?: (string) $this->id;
    }
}
