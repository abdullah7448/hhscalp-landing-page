<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * The single product sold on the landing page (content and prices from hhscalp.com).
 * Safe to re-run: an existing product is left untouched.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $category = Category::firstOrCreate(['slug' => 'combo'], ['name' => 'Combo', 'is_active' => true]);

        $product = Product::firstOrCreate(['slug' => 'scalp-care-combo'], [
            'category_id' => $category->id,
            'name' => 'Scalp Care Combo',
            'sku' => 'HSCC',
            'short_description' => 'সোরিয়াসিস, খুশকি ও ফাংগাল ইনফেকশন দূর করতে স্ক্যাল্প কেয়ার কম্বো।',
            'regular_price' => 3530,
            'sale_price' => 1150,
            'track_stock' => false,
            'stock' => 0,
            'max_quantity' => 10,
            'main_image' => 'images/hh/combo.webp',
            'bizmation_title' => 'Scalp Care Combo -[HSCC]',
            'meta_title' => 'Scalp Care Combo — স্ক্যাল্প কেয়ার কম্বো',
            'meta_description' => 'সোরিয়াসিস, খুশকি ও ফাংগাল ইনফেকশন দূর করতে স্ক্যাল্প কেয়ার কম্বো। ক্যাশ অন ডেলিভারি, ফ্রি ডেলিভারি।',
            'is_active' => true,
        ]);

        if (! $product->packages()->exists()) {
            $product->packages()->create([
                'name' => 'Scalp Care Combo', 'units' => 1, 'price' => 1150, 'regular_price' => 3530,
                'is_default' => true, 'is_active' => true, 'sort_order' => 0,
            ]);
        }
    }
}
