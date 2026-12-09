<?php

namespace Tests;

use App\Models\Product;
use App\Models\ProductPackage;
use App\Support\Settings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials(); // send cookies with JSON requests, like a browser on the same origin
    }

    protected function seedStore(): Product
    {
        $this->seed(DatabaseSeeder::class);

        return Product::where('slug', 'scalp-care-combo')->firstOrFail();
    }

    protected function package(Product $p): ProductPackage
    {
        return $p->packages()->firstOrFail();
    }

    protected function settings(array $values): void
    {
        app(Settings::class)->setMany($values);
    }

    protected function enableMeta(array $extra = []): void
    {
        $this->settings($extra + [
            'meta.enabled' => true,
            'meta.pixel_id' => '123456789012345',
            'meta.access_token' => 'EAAtestSECRETtoken1234567890',
            'meta.browser_enabled' => true,
            'meta.server_enabled' => true,
        ]);
    }

    protected function enableBizmation(array $extra = []): void
    {
        $this->settings($extra + [
            'bizmation.enabled' => true,
            'bizmation.access_token' => 'biz-SECRET-token-abc',
            'bizmation.inventory_id' => '12345',
        ]);
    }

    protected function checkoutPayload(Product $p, array $over = []): array
    {
        return $over + [
            'name' => 'Md Rahim Uddin',
            'phone' => '01712345678',
            'address' => 'House 1, Road 2, Mirpur, Dhaka',
            'product_id' => $p->id,
            'package_id' => $this->package($p)->id,
            'quantity' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ];
    }
}
