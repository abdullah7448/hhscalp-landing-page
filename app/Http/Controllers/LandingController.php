<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\Meta\EventFactory;
use App\Services\Meta\MetaTracker;
use App\Services\Meta\SafeData;
use App\Services\Meta\UserData;
use App\Support\Consent;
use App\Support\OrderGuard;
use App\Support\Settings;
use Illuminate\Http\Request;

class LandingController extends Controller
{
    public function home(Request $request, MetaTracker $meta, Settings $settings)
    {
        // Team test link: ?tester=KEY turns tester mode on, ?tester=off turns it off. Redirect so the key never reaches tracking.
        if ($request->has('tester')) {
            $to = redirect()->to(url('/'));
            if ($request->query('tester') === 'off') {
                return $to->withoutCookie(OrderGuard::TESTER);
            }
            if (OrderGuard::validKey($request->query('tester'))) {
                return $to->withCookie(OrderGuard::testerCookie())->withoutCookie(OrderGuard::ORDERED);
            }

            return $to;
        }

        $product = Product::where('is_active', true)->find(setting('store.default_product_id'))
            ?? Product::where('is_active', true)->orderBy('id')->first();
        abort_unless($product, 404);

        $product->load(['category', 'activePackages']);
        $package = $product->activePackages->firstWhere('is_default', true) ?? $product->activePackages->first();
        abort_unless($package, 404);

        $tracking = [
            'consentMode' => Consent::mode(),
            'pixelId' => $meta->browserEnabled() ? (string) setting('meta.pixel_id') : null,
            'events' => collect([...EventFactory::BROWSER_EVENTS, ...EventFactory::CUSTOM_EVENTS])->mapWithKeys(fn ($e) => [$e => $meta->eventEnabled($e)])->all(),
            // What the browser Pixel may send, same rules as the Conversions API copy.
            'metaSections' => SafeData::SECTIONS,
            'metaName' => SafeData::text($product->name),
            'metaCategory' => SafeData::text($product->category?->name),
            'clarityId' => $settings->bool('clarity.enabled') ? (string) setting('clarity.project_id') : null,
            'endpoint' => route('track.event'),
            'behaviorEndpoint' => route('track.behavior'),
            'incompleteEndpoint' => $settings->bool('checkout.capture_abandoned') ? route('checkout.incomplete') : null,
            'advancedMatching' => array_filter(['country' => UserData::hash(strtolower((string) setting('store.country_code', 'bd')))]),
        ];

        $productData = [
            'id' => $product->id,
            'contentId' => $product->contentId(),
            'name' => $product->name,
            'category' => $product->category?->name,
            'maxQty' => (int) $product->max_quantity ?: 10,
            'price' => (float) $package->price,
            'packageId' => $package->id,
            'deliveryCharge' => (float) setting('delivery.charge', 0),
            'currency' => setting('store.currency', 'BDT'),
        ];

        $meta->resendPurchases();

        $recentOrder = OrderGuard::recentOrder($request);
        $tester = OrderGuard::isTester($request);

        return response()->view('landing.show', compact('product', 'package', 'tracking', 'productData', 'recentOrder', 'tester'))
            ->header('Cache-Control', 'no-store, private');
    }
}
