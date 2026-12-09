<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\Meta\EventFactory;
use App\Services\Meta\MetaTracker;
use App\Support\Consent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Receives the server copy of a browser Pixel event (same event_name + event_id)
 * and queues it for the Conversions API. Purchase is NOT accepted here: it is
 * only ever created by the order service.
 */
class TrackingController extends Controller
{
    public function store(Request $request, MetaTracker $meta, EventFactory $factory): JsonResponse
    {
        $data = $request->validate([
            'event_name' => ['required', Rule::in(EventFactory::BROWSER_EVENTS)],
            'event_id' => ['required', 'string', 'regex:/^[A-Za-z0-9\-_.]{8,64}$/'],
            'source_url' => ['required', 'string', 'max:2000'],
            'product_id' => ['nullable', 'integer'],
            'package_id' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        if (! Consent::allowsMarketing($request) || ! $meta->eventEnabled($data['event_name'])) {
            return response()->json(['queued' => false]);
        }

        // Only URLs on this site are accepted as event_source_url.
        $host = parse_url($data['source_url'], PHP_URL_HOST);
        if (! $host || strcasecmp($host, $request->getHost()) !== 0) {
            return response()->json(['queued' => false], 422);
        }

        $product = $data['product_id'] ?? null ? Product::with('category')->where('is_active', true)->find($data['product_id']) : null;
        if ($data['event_name'] !== 'PageView' && ! $product) {
            return response()->json(['queued' => false], 422);
        }
        $package = $product ? $product->activePackages()->find($data['package_id'] ?? null) : null;

        $event = $factory->fromBrowserRequest($request, $data['event_name'], $data['event_id'], $data['source_url'], $product, $package, (int) ($data['quantity'] ?? 1));
        $row = $meta->record($event, 'browser', null, true);
        $meta->dispatch($row);

        return response()->json(['queued' => (bool) $row]);
    }
}
