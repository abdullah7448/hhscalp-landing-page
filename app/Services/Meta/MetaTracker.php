<?php

namespace App\Services\Meta;

use App\Jobs\SendMetaEvent;
use App\Models\Order;
use App\Models\TrackingEvent;
use App\Support\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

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

    /**
     * Purchases that never reached the Conversions API (Meta down, bad token, PHP stopped early) are sent again
     * with the same event_id. Runs after a landing page response, at most once every 5 minutes: no cron needed.
     * Meta accepts events up to 7 days old but only deduplicates against the browser copy for 48 hours.
     */
    public function resendPurchases(): void
    {
        try {
            if (! $this->serverEnabled() || ! $this->eventEnabled('Purchase') || ! Cache::add('meta.resend_purchases', 1, 300)) {
                return;
            }
            $ids = TrackingEvent::where('event_name', 'Purchase')->where('attempts', '<', 30)
                ->where(fn ($w) => $w->where('event_time', '>=', now()->subHours(47))
                    ->orWhere(fn ($x) => $x->where('browser_sent', false)->where('event_time', '>=', now()->subDays(6))))
                ->where(fn ($w) => $w->where(fn ($x) => $x->whereIn('status', ['pending', 'sending'])->where('updated_at', '<', now()->subMinutes(10)))
                    ->orWhere(fn ($x) => $x->where('status', 'failed')->where('updated_at', '<', now()->subHour())))
                ->orderBy('id')->limit(5)->pluck('id');
            TrackingEvent::whereIn('id', $ids)->where('status', 'sending')->update(['status' => 'pending']);
            foreach ($ids as $id) {
                SendMetaEvent::dispatchAfterResponse($id);
            }
        } catch (\Throwable $e) {
            report($e); // must never break the landing page
        }
    }

    private function isDuplicate(QueryException $e): bool
    {
        return in_array($e->errorInfo[1] ?? null, [1062, 19], true) || str_contains($e->getMessage(), 'UNIQUE');
    }
}
