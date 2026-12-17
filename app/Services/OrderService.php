<?php

namespace App\Services;

use App\Models\FailedOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Services\Bizmation\BizmationSync;
use App\Services\Meta\EventFactory;
use App\Services\Meta\MetaTracker;
use App\Support\Attribution;
use App\Support\Consent;
use App\Support\Phone;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderService
{
    public function __construct(private MetaTracker $meta, private BizmationSync $bizmation, private VisitorService $visitors) {}

    /** Server-side price calculation. Browser-submitted prices are never used. */
    public function quote(Product $product, ProductPackage $package, int $quantity): array
    {
        $quantity = max(1, min($quantity, (int) $product->max_quantity ?: 10));
        $unit = (float) $package->price;
        $subtotal = round($unit * $quantity, 2);
        $delivery = round((float) setting('delivery.charge', 0), 2);

        return [
            'quantity' => $quantity,
            'unit_price' => $unit,
            'regular_unit_price' => $package->regular_price !== null ? (float) $package->regular_price : null,
            'subtotal' => $subtotal,
            'delivery_charge' => $delivery,
            'discount' => 0.0,
            'total' => round($subtotal + $delivery, 2),
        ];
    }

    public function resolve(?int $productId, ?int $packageId): array
    {
        $product = Product::query()->where('is_active', true)->find($productId);
        if (! $product) {
            throw new OrderException('invalid_package', 'Product not available');
        }
        $package = $product->activePackages()->whereKey($packageId)->first();
        if (! $package) {
            throw new OrderException('invalid_package', 'Package not available');
        }

        return [$product, $package];
    }

    /**
     * Create an order exactly once per idempotency key.
     *
     * @param  array{name:string, phone:string, address:string, note?:?string, product_id:int, package_id:int, quantity:int, idempotency_key:string, draft_key?:?string}  $data
     * @return array{0: Order, 1: bool} [order, wasCreatedNow]
     */
    public function place(array $data, Request $request): array
    {
        if ($existing = Order::where('idempotency_key', $data['idempotency_key'])->first()) {
            return [$existing, false];
        }

        [$product, $package] = $this->resolve($data['product_id'], $data['package_id']);
        $q = $this->quote($product, $package, (int) $data['quantity']);
        $attr = Attribution::forOrder($request);

        try {
            $order = DB::transaction(function () use ($data, $product, $package, $q, $attr) {
                if ($product->track_stock) {
                    $locked = Product::whereKey($product->id)->lockForUpdate()->first();
                    $units = $package->units * $q['quantity'];
                    if ($locked->stock < $units) {
                        throw new OrderException('out_of_stock', 'Insufficient stock');
                    }
                    $locked->decrement('stock', $units);
                }

                $order = Order::create([
                    'order_number' => $this->orderNumber(),
                    'public_token' => Str::random(48),
                    'idempotency_key' => $data['idempotency_key'],
                    'status' => 'pending',
                    'customer_name' => $data['name'],
                    'customer_phone' => Phone::normalize($data['phone']),
                    'customer_address' => $data['address'],
                    'note' => $data['note'] ?? null,
                    'subtotal' => $q['subtotal'],
                    'delivery_charge' => $q['delivery_charge'],
                    'discount' => $q['discount'],
                    'total' => $q['total'],
                    'currency' => setting('store.currency', 'BDT'),
                    'payment_method' => 'cod',
                    'purchase_event_id' => 'purchase.'.Str::uuid(),
                ] + $attr + Attribution::labels($attr));

                $order->items()->create([
                    'product_id' => $product->id,
                    'product_package_id' => $package->id,
                    'product_name' => $product->name,
                    'package_name' => $package->name,
                    'image' => $product->main_image,
                    'units' => $package->units,
                    'quantity' => $q['quantity'],
                    'unit_price' => $q['unit_price'],
                    'regular_unit_price' => $q['regular_unit_price'],
                    'line_total' => $q['subtotal'],
                ]);

                // Outbox row written in the same transaction as the order: one Purchase per order.
                $purchase = $this->meta->recordPurchase($order);
                $this->meta->dispatch($purchase);

                // A recovered abandoned checkout is no longer "failed".
                FailedOrder::query()
                    ->where(function ($w) use ($data, $order) {
                        if (! empty($data['draft_key'])) {
                            $w->orWhere('draft_key', $data['draft_key']);
                        }
                        $w->orWhere(fn ($x) => $x->where('customer_phone', $order->customer_phone)->where('created_at', '>=', now()->subDay()));
                    })
                    ->whereNull('converted_order_id')
                    ->update(['converted_order_id' => $order->id]);


                return $order;
            });
        } catch (QueryException $e) {
            // Concurrent double-submit with the same key: return the winner.
            if (($e->errorInfo[1] ?? null) === 1062 && ($existing = Order::where('idempotency_key', $data['idempotency_key'])->first())) {
                return [$existing, false];
            }
            throw $e;
        }

        $this->quietly(fn () => $this->visitors->orderPlaced($order));

        // Sent to Bizmation right away, in this request (no queue).
        $this->sendToBizmation(fn () => $this->bizmation->syncOrder($order));

        return [$order, true];
    }

    /**
     * Record a checkout that did not become an order and report it to Bizmation
     * (custom-ft). One record per draft key; re-reports are ignored.
     */
    public function recordFailure(array $data, Request $request, string $reason, ?string $detail = null): ?FailedOrder
    {
        $phone = Phone::normalize($data['phone'] ?? null);
        $name = trim((string) ($data['name'] ?? ''));
        $address = trim((string) ($data['address'] ?? ''));
        if (! $phone || $name === '' || $address === '') {
            return null; // Bizmation requires all three
        }

        // Customer already ordered recently with this phone: not an abandoned checkout.
        if ($reason === 'abandoned' && Order::where('customer_phone', $phone)->where('created_at', '>=', now()->subDay())->exists()) {
            return null;
        }

        // Returning visitors who drop off again: at most one failed order per phone per 24 hours.
        if ($reason === 'abandoned' && ($recent = FailedOrder::where('customer_phone', $phone)->where('reason', 'abandoned')
            ->whereNull('converted_order_id')->where('created_at', '>=', now()->subDay())->latest('id')->first())) {
            return $recent;
        }

        $product = Product::find($data['product_id'] ?? null);
        $package = $product ? ProductPackage::where('product_id', $product->id)->find($data['package_id'] ?? null) : null;
        $package ??= $product?->activePackages()->first();
        $q = ($product && $package) ? $this->quote($product, $package, (int) ($data['quantity'] ?? 1)) : null;
        $key = $data['draft_key'] ?? null;
        $key = (is_string($key) && preg_match('/^[A-Za-z0-9\-_.]{8,64}$/', $key)) ? $key : 'srv-'.Str::uuid();

        $attr = Attribution::forOrder($request);
        unset($attr['marketing_consent'], $attr['referrer']);

        try {
            $failed = FailedOrder::firstOrCreate(['draft_key' => $key], [
                'reason' => $reason,
                'reason_detail' => $detail ? Str::limit($detail, 1000) : null,
                'customer_name' => Str::limit($name, 120, ''),
                'customer_phone' => $phone,
                'customer_address' => Str::limit($address, 500, ''),
                'product_id' => $product?->id,
                'product_package_id' => $package?->id,
                'product_name' => $product?->name,
                'package_name' => $package?->name,
                'quantity' => $q['quantity'] ?? 1,
                'unit_price' => $q['unit_price'] ?? 0,
                'delivery_charge' => $q['delivery_charge'] ?? 0,
                'total' => $q['total'] ?? 0,
            ] + $attr);
        } catch (QueryException $e) {
            return FailedOrder::where('draft_key', $key)->first();
        }

        if ($failed->wasRecentlyCreated) {
            $this->quietly(fn () => $this->visitors->orderFailed($failed));
            if ($reason === 'abandoned' && $this->meta->eventEnabled('IncompleteOrder') && Consent::allowsMarketing($request)) {
                $this->quietly(fn () => $this->meta->dispatch($this->meta->record(app(EventFactory::class)->incompleteOrder($failed, $request), 'server')));
            }
            $this->sendToBizmation(fn () => $this->bizmation->syncFailedOrder($failed));
        }

        return $failed;
    }

    /** Dashboard / tracking extras must never break checkout. */
    private function quietly(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** A Bizmation problem must never break the customer's checkout; the outcome is stored on the record. */
    private function sendToBizmation(callable $send): void
    {
        try {
            $send();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function orderNumber(): string
    {
        do {
            // random suffix without ambiguous characters (0/O, 1/I)
            $suffix = strtr(strtoupper(Str::random(5)), ['O' => 'X', '0' => '7', 'I' => 'Y', '1' => '8']);
            $n = 'HH'.now()->format('ymd').$suffix;
        } while (Order::where('order_number', $n)->exists());

        return $n;
    }
}
