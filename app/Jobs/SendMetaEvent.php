<?php

namespace App\Jobs;

use App\Models\TrackingEvent;
use App\Services\Meta\CapiClient;
use App\Support\Settings;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Sends one stored event to the Conversions API. Dispatched "after response",
 * so it runs in the same PHP request once the visitor already has the page.
 * A transient error gets one immediate retry with the same event_id.
 */
class SendMetaEvent
{
    use Dispatchable;

    public const MAX_TRIES = 2;

    public function __construct(public int $trackingEventId) {}

    public function handle(CapiClient $client, Settings $settings): void
    {
        // Atomic claim: an event is only ever sent by one process.
        $claimed = TrackingEvent::whereKey($this->trackingEventId)
            ->whereIn('status', ['pending', 'failed'])
            ->update(['status' => 'sending', 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        $event = TrackingEvent::findOrFail($this->trackingEventId);

        $pixel = (string) $settings->get('meta.pixel_id');
        $token = (string) $settings->get('meta.access_token');
        if (! $settings->bool('meta.enabled') || ! $settings->bool('meta.server_enabled') || $pixel === '' || $token === '') {
            $event->update(['status' => 'skipped', 'last_error' => 'Server-side tracking disabled at send time']);

            return;
        }

        $testCode = $settings->get('meta.test_event_code') ?: null;
        $attempts = $event->attempts;
        do {
            $attempts++;
            $result = $client->send([$event->payload], $pixel, $token, $testCode, (string) $settings->get('meta.graph_version', 'v24.0'));
            $again = ! $result['ok'] && $result['retryable'] && $attempts < self::MAX_TRIES;
            if ($again) {
                usleep(500_000);
            }
        } while ($again);

        $event->update($result['ok']
            ? ['status' => 'sent', 'attempts' => $attempts, 'sent_at' => now(), 'last_error' => null, 'response' => $result['body'], 'test_mode' => (bool) $testCode]
            : ['status' => 'failed', 'attempts' => $attempts, 'last_error' => mb_substr((string) $result['error'], 0, 2000), 'response' => $result['body']]);
    }
}
