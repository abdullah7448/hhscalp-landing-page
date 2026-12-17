<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\TrackingEvent;
use App\Services\Meta\EventFactory;
use App\Services\Meta\MetaTracker;
use App\Services\Meta\UserData;
use App\Support\Attribution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    /** Order confirmation + invoice. URL contains a 48-char random token, not the order ID. */
    public function success(Request $request, Order $order, MetaTracker $meta, EventFactory $factory)
    {
        $order->load('items.product');

        $pixel = null;
        // First view by the buyer: the checkout's session flag, or the same browser within an hour
        // (a tracking request running at the same moment can overwrite the session and lose the flag).
        $flag = $request->session()->pull('purchase_pixel');
        $buyer = $flag === $order->id
            || ($order->visitor_id && Attribution::visitorId($request) === $order->visitor_id && $order->created_at->gt(now()->subHour()));
        if ($buyer && $order->marketing_consent && $meta->browserEnabled() && $meta->eventEnabled('Purchase')) {
            // Mark atomically so a refresh / second tab never renders a second browser Purchase.
            $first = DB::table('orders')->where('id', $order->id)->whereNull('purchase_browser_rendered_at')
                ->update(['purchase_browser_rendered_at' => now()]);
            if ($first) {
                TrackingEvent::where('order_id', $order->id)->where('event_name', 'Purchase')->update(['browser_sent' => true]);
                $event = $factory->purchase($order);
                $pixel = [
                    'eventId' => $order->purchase_event_id,
                    'params' => EventFactory::pixelParams($event),
                    'advancedMatching' => UserData::forPixel([
                        'name' => $order->customer_name, 'phone' => $order->customer_phone,
                        'external_id' => $order->visitor_id, 'country' => setting('store.country_code'),
                    ]),
                ];
            }
        }

        return response()->view('order.success', [
            'order' => $order,
            'purchasePixel' => $pixel,
            'pixelId' => $pixel ? (string) setting('meta.pixel_id') : null,
            'clarityId' => app(\App\Support\Settings::class)->bool('clarity.enabled') ? (string) setting('clarity.project_id') : null,
        ])->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
