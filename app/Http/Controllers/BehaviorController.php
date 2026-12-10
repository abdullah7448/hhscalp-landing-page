<?php

namespace App\Http\Controllers;

use App\Services\VisitorService;
use App\Support\Attribution;
use App\Support\Consent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Behaviour batches from landing.js (visits, clicks, scroll, sections, video, form, identity).
 * Sent with fetch keepalive / sendBeacon, so the response body is not used.
 */
class BehaviorController extends Controller
{
    public function store(Request $request, VisitorService $visitors): JsonResponse
    {
        if (! Consent::allowsMarketing($request)) {
            return response()->json(['ok' => false]);
        }
        $data = $request->validate([
            'visitor_id' => ['nullable', 'string', 'max:64'],
            'session_id' => ['required', 'string', 'regex:/^[A-Za-z0-9\-]{16,64}$/'],
            'events' => ['present', 'array', 'max:60'],
            'events.*.type' => ['required', Rule::in(VisitorService::TYPES)],
            'events.*.name' => ['nullable', 'string', 'max:200'],
            'events.*.data' => ['nullable', 'array'],
            'events.*.t' => ['nullable', 'integer'],
            'identity' => ['nullable', 'array'],
            'identity.name' => ['nullable', 'string', 'max:120'],
            'identity.phone' => ['nullable', 'string', 'max:30'],
            'identity.address' => ['nullable', 'string', 'max:500'],
            'summary' => ['nullable', 'array'],
            'summary.max_scroll' => ['nullable', 'integer', 'min:0', 'max:100'],
            'summary.last_section' => ['nullable', 'string', 'max:40'],
            'summary.active' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'summary.pv' => ['nullable', 'string', 'regex:/^[A-Za-z0-9\-]{8,40}$/'],
        ]);

        // The cookie is the identity; the browser's copy is used only if the cookie is gone.
        $uuid = Attribution::visitorId($request);
        if (! Attribution::validVisitorId($uuid)) {
            $uuid = $data['visitor_id'] ?? null;
        }
        if (! Attribution::validVisitorId($uuid)) {
            return response()->json(['ok' => false], 422);
        }

        $visitors->ingest($request, $uuid, $data);

        return response()->json(['ok' => true]);
    }
}
