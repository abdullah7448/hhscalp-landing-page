<?php

namespace App\Services\Meta;

use App\Jobs\SendMetaEvent;
use App\Models\Order;
use App\Models\TrackingEvent;
use App\Support\Settings;
use Illuminate\Database\QueryException;

/**
 * Meta event log. Each (event_name, event_id) is stored once (deduplication),
 * then sent to the Conversions API after the response.
 */
class MetaTracker
{
    public function __construct(private Settings $settings, private EventFactory $factory) {}

    public function enabled(): bool
    {
        return $this->settings->bool('meta.enabled') && $this->settings->get('meta.pixel_id');
    }

    public function eventEnabled(string $event): bool
    {
        return $this->enabled() && $this->settings->bool('meta.event.'.$event);
    }

    public function browserEnabled(): bool
    {
        return $this->enabled() && $this->settings->bool('meta.browser_enabled');
    }

    public function serverEnabled(): bool
    {
        return $this->enabled() && $this->settings->bool('meta.server_enabled') && $this->settings->has('meta.access_token');
    }

    /**
     * Store an event in the outbox. Returns null when it already exists (deduplicated).
     * Call inside the caller's DB transaction where atomicity matters (Purchase).
     */
    public function record(array $event, string $source, ?Order $order = null, bool $browserSent = false): ?TrackingEvent
    {
        $server = $this->serverEnabled();
        try {
            return TrackingEvent::create([
                'event_name' => $event['event_name'],
                'event_id' => $event['event_id'],
                'order_id' => $order?->id,
                'source' => $source,
                'browser_sent' => $browserSent,
                'status' => $server ? 'pending' : 'skipped',
                'last_error' => $server ? null : 'Server-side (CAPI) tracking disabled or access token missing',
                'payload' => $event,
                'test_mode' => (bool) $this->settings->get('meta.test_event_code'),
                'event_time' => now()->setTimestamp($event['event_time']),
            ]);
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return null;
            }
            throw $e;
        }
    }

    public function dispatch(?TrackingEvent $event): void
    {
        if ($event && $event->status === 'pending') {
            // Runs in this same PHP process right after the response is sent: no queue worker needed.
            SendMetaEvent::dispatchAfterResponse($event->id);
        }
    }

    public function recordPurchase(Order $order): ?TrackingEvent
    {
        if (! $this->eventEnabled('Purchase') || ! $order->marketing_consent) {
            return null;
        }

        return $this->record($this->factory->purchase($order), 'server', $order);
    }

    private function isDuplicate(QueryException $e): bool
    {
        return in_array($e->errorInfo[1] ?? null, [1062, 19], true) || str_contains($e->getMessage(), 'UNIQUE');
    }
}
