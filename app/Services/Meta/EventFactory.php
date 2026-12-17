<?php

namespace App\Services\Meta;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Support\Attribution;
use Illuminate\Http\Request;

/**
 * Builds Meta event bodies. Product/price data always comes from the database,
 * never from values posted by the browser.
 */
class EventFactory
{
    public const BROWSER_EVENTS = ['PageView', 'ViewContent', 'AddToCart', 'InitiateCheckout'];

    /** Custom (non-standard) events for Custom Audiences: section engagement, video watching, CTA clicks, return visits. */
    public const CUSTOM_EVENTS = ['ReturningVisitor', 'SectionView', 'VideoProgress', 'CTAClick'];

    public function productCustomData(Product $product, ?ProductPackage $package, int $quantity): array
    {
        $unit = $package ? (float) $package->price : $product->price();
        $quantity = max(1, $quantity);

        return array_filter([
            'content_ids' => [$product->contentId()],
            'content_type' => 'product',
            'content_name' => SafeData::text($product->name),
            'content_category' => SafeData::text($product->category?->name),
            'contents' => [['id' => $product->contentId(), 'quantity' => $quantity, 'item_price' => $unit]],
            'num_items' => $quantity,
            'value' => round($unit * $quantity, 2),
            'currency' => setting('store.currency', 'BDT'),
        ], fn ($v) => $v !== null);
    }

    public function fromBrowserRequest(Request $request, string $eventName, string $eventId, string $sourceUrl, ?Product $product, ?ProductPackage $package, int $quantity, array $params = []): array
    {
        // Name/phone the visitor typed earlier (this or a previous visit) improve match quality.
        $visitor = app(\App\Services\VisitorService::class)->find(Attribution::visitorId($request));

        $event = [
            'event_name' => $eventName,
            'event_time' => time(),
            'event_id' => $eventId,
            'event_source_url' => SafeData::url($sourceUrl),
            'action_source' => 'website',
            'user_data' => UserData::build([
                'name' => $visitor?->name,
                'phone' => $visitor?->phone,
                'external_id' => Attribution::visitorId($request),
                'fbp' => Attribution::fbp($request),
                'fbc' => Attribution::fbc($request),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'country' => setting('store.country_code'),
            ]),
        ];
        if (in_array($eventName, self::CUSTOM_EVENTS, true)) {
            $cd = array_filter(SafeData::params($params), fn ($v) => $v !== null && $v !== '');
            if ($product) {
                $cd += ['content_ids' => [$product->contentId()], 'content_name' => SafeData::text($product->name), 'content_category' => SafeData::text($product->category?->name)];
            }
            $event['custom_data'] = array_filter($cd, fn ($v) => $v !== null);
        } elseif ($eventName !== 'PageView' && $product) {
            $event['custom_data'] = $this->productCustomData($product, $package, $quantity);
        }

        return $event;
    }

    public function purchase(Order $order): array
    {
        $order->loadMissing('items.product.category');
        $first = $order->items->first();
        $product = $first?->product;

        $contents = $order->items->map(fn ($i) => [
            'id' => $i->product?->contentId() ?? (string) $i->product_id,
            'quantity' => (int) $i->quantity,
            'item_price' => (float) $i->unit_price,
        ])->values()->all();

        return [
            'event_name' => 'Purchase',
            'event_time' => $order->created_at->getTimestamp(),
            'event_id' => $order->purchase_event_id,
            'event_source_url' => SafeData::url($order->landing_url ?: url('/')),
            'action_source' => 'website',
            'user_data' => UserData::build([
                'name' => $order->customer_name,
                'phone' => $order->customer_phone,
                'external_id' => $order->visitor_id,
                'fbp' => $order->fbp,
                'fbc' => $order->fbc,
                'ip' => $order->ip_address,
                'user_agent' => $order->user_agent,
                'country' => setting('store.country_code'),
            ]),
            'custom_data' => array_filter([
                'value' => (float) $order->total,
                'currency' => $order->currency,
                'content_ids' => array_column($contents, 'id'),
                'content_type' => 'product',
                'content_name' => SafeData::text($first?->product_name),
                'content_category' => SafeData::text($product?->category?->name),
                'contents' => $contents,
                'num_items' => (int) $order->items->sum('quantity'),
                'order_id' => $order->order_number,
            ], fn ($v) => $v !== null),
        ];
    }

    /** Server-only custom event when a visitor leaves a filled-in order form (failed / incomplete order). */
    public function incompleteOrder(\App\Models\FailedOrder $f, Request $request): array
    {
        $product = $f->product_id ? Product::with('category')->find($f->product_id) : null;

        return [
            'event_name' => 'IncompleteOrder',
            'event_time' => time(),
            'event_id' => 'incomplete.'.$f->id,
            'event_source_url' => SafeData::url($f->landing_url ?: url('/')),
            'action_source' => 'website',
            'user_data' => UserData::build([
                'name' => $f->customer_name,
                'phone' => $f->customer_phone,
                'external_id' => $f->visitor_id,
                'fbp' => Attribution::fbp($request),
                'fbc' => Attribution::fbc($request),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'country' => setting('store.country_code'),
            ]),
            'custom_data' => array_filter([
                'value' => (float) $f->total,
                'currency' => setting('store.currency', 'BDT'),
                'content_ids' => $product ? [$product->contentId()] : null,
                'content_name' => SafeData::text($f->product_name),
                'content_category' => SafeData::text($product?->category?->name),
                'reason' => $f->reason,
            ], fn ($v) => $v !== null),
        ];
    }

    /** Browser (Pixel) parameters matching a server event's custom_data. */
    public static function pixelParams(array $event): array
    {
        $cd = $event['custom_data'] ?? [];
        unset($cd['order_id']);

        return $cd;
    }
}
