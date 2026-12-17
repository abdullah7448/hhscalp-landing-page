<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\Meta\EventFactory;
use App\Services\Meta\MetaTracker;
use App\Services\Meta\SafeData;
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
            'event_name' => ['required', Rule::in(array_merge(EventFactory::BROWSER_EVENTS, EventFactory::CUSTOM_EVENTS))],
            'event_id' => ['required', 'string', 'regex:/^[A-Za-z0-9\-_.]{8,64}$/'],
            'source_url' => ['required', 'string', 'max:2000'],
            'product_id' => ['nullable', 'integer'],
            'package_id' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'params' => ['nullable', 'array'],
            'params.section' => ['nullable', 'string', 'regex:/^[a-z_]{2,40}$/'],
            'params.video_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_\-]{3,40}$/'],
            'params.percent' => ['nullable', 'integer', Rule::in([25, 50, 75, 95, 100])],
            'params.button' => ['nullable', 'string', 'max:80'],
            'params.visits' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $custom = in_array($data['event_name'], EventFactory::CUSTOM_EVENTS, true);

        if (! Consent::allowsMarketing($request) || ! $meta->eventEnabled($data['event_name'])
            || ($data['event_name'] === 'SectionView' && ! SafeData::sectionAllowed($data['params']['section'] ?? null))) {
            return response()->json(['queued' => false]);
        }

        // Only URLs on this site are accepted as event_source_url.
        $host = parse_url($data['source_url'], PHP_URL_HOST);
        if (! $host || strcasecmp($host, $request->getHost()) !== 0) {
            return response()->json(['queued' => false], 422);
        }

        $product = $data['product_id'] ?? null ? Product::with('category')->where('is_active', true)->find($data['product_id']) : null;
        if ($data['event_name'] !== 'PageView' && ! $custom && ! $product) {
            return response()->json(['queued' => false], 422);
        }
        $package = $product ? $product->activePackages()->find($data['package_id'] ?? null) : null;

        $event = $factory->fromBrowserRequest($request, $data['event_name'], $data['event_id'], $data['source_url'], $product, $package, (int) ($data['quantity'] ?? 1), $custom ? array_intersect_key($data['params'] ?? [], array_flip(['section', 'video_id', 'percent', 'button', 'visits'])) : []);
        $row = $meta->record($event, 'browser', null, true);
        $meta->dispatch($row);

        return response()->json(['queued' => (bool) $row]);
    }
}
