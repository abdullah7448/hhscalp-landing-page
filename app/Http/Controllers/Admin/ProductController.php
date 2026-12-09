<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Products: name, ID (SKU), category and price are what Meta receives
 * (content_name, content_ids, content_category, value) and what Bizmation receives.
 */
class ProductController extends Controller
{
    public function index(Settings $settings)
    {
        return view('admin.products.index', [
            'products' => Product::with(['category', 'packages'])->orderBy('id')->get(),
            'landingId' => (int) $settings->get('store.default_product_id'),
        ]);
    }

    public function create()
    {
        return view('admin.products.form', [
            'product' => new Product(['is_active' => true, 'max_quantity' => 10]),
            'categories' => Category::orderBy('name')->get(),
            'onLanding' => ! Product::exists(),
        ]);
    }

    public function store(Request $request, Settings $settings)
    {
        $product = DB::transaction(function () use ($request) {
            $product = Product::create($this->data($request));
            $this->syncPackage($product);

            return $product;
        });
        $this->landing($request, $product, $settings);

        return redirect()->route('admin.products.index')->with('ok', 'Product added.');
    }

    public function edit(Product $product, Settings $settings)
    {
        return view('admin.products.form', [
            'product' => $product,
            'categories' => Category::orderBy('name')->get(),
            'onLanding' => (int) $settings->get('store.default_product_id') === $product->id,
        ]);
    }

    public function update(Request $request, Product $product, Settings $settings)
    {
        DB::transaction(function () use ($request, $product) {
            $product->update($this->data($request, $product));
            $this->syncPackage($product);
        });
        $this->landing($request, $product, $settings);

        return redirect()->route('admin.products.index')->with('ok', 'Product saved.');
    }

    public function destroy(Product $product, Settings $settings)
    {
        if ((int) $settings->get('store.default_product_id') === $product->id) {
            return back()->with('error', 'This product is on the landing page. Put another product on the landing page first.');
        }
        $product->delete(); // past orders keep their own copy of name and price

        return redirect()->route('admin.products.index')->with('ok', 'Product deleted.');
    }

    private function data(Request $request, ?Product $product = null): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'sku' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-.]+$/', Rule::unique('products', 'sku')->ignore($product?->id)],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'regular_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'lte:regular_price'],
            'bizmation_title' => ['nullable', 'string', 'max:190'],
            'max_quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], ['sku.regex' => 'Product ID may contain only English letters, digits, - _ .']);

        $data = [
            'name' => $v['name'],
            'sku' => $v['sku'] ?? null,
            'category_id' => $v['category_id'] ?? null,
            'regular_price' => $v['regular_price'],
            'sale_price' => $v['sale_price'] ?? null,
            'bizmation_title' => $v['bizmation_title'] ?? null,
            'max_quantity' => $v['max_quantity'] ?? 10,
            'track_stock' => $request->boolean('track_stock'),
            'stock' => (int) ($v['stock'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
        if (! $product) {
            $data['slug'] = $this->slug($v['name']);
        }
        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $name = Str::random(24).'.'.strtolower($file->extension() ?: 'jpg');
            $file->move(public_path('uploads/products'), $name);
            $data['main_image'] = 'uploads/products/'.$name;
        }

        return $data;
    }

    /** The checkout charges the package price, so keep one package in step with the product price. */
    private function syncPackage(Product $product): void
    {
        $sale = $product->sale_price !== null ? (float) $product->sale_price : null;
        $package = $product->packages()->orderByDesc('is_default')->first() ?? $product->packages()->make(['units' => 1, 'sort_order' => 0]);
        $package->fill([
            'name' => $product->name,
            'price' => $sale ?? (float) $product->regular_price,
            'regular_price' => $sale !== null ? (float) $product->regular_price : null,
            'is_default' => true,
            'is_active' => true,
        ])->save();
    }

    private function landing(Request $request, Product $product, Settings $settings): void
    {
        if ($request->boolean('on_landing')) {
            $settings->save(['store.default_product_id' => $product->id]);
        }
    }

    private function slug(string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        for ($i = 2; Product::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
