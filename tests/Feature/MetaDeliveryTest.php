<?php

namespace Tests\Feature;

use App\Models\TrackingEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function placeOrder(): void
    {
        $p = $this->seedStore();
        $this->postJson('/checkout', $this->checkoutPayload($p))->assertOk();
    }

    public function test_transient_failure_is_retried_inline_with_same_event_id(): void
    {
        Http::fakeSequence('graph.facebook.com/*')
            ->push(['error' => ['message' => 'Service temporarily unavailable', 'code' => 2, 'is_transient' => true]], 503)
            ->push(['events_received' => 1], 200);
        $this->enableMeta();
        $this->placeOrder();

        $e = TrackingEvent::sole();
        $this->assertSame('sent', $e->status);
        $this->assertSame(2, $e->attempts);
        Http::assertSentCount(2);
        $ids = collect(Http::recorded())->map(fn ($p) => $p[0]['data'][0]['event_id'])->unique();
        $this->assertSame([$e->event_id], $ids->values()->all());
    }

    public function test_permanent_error_is_not_retried_automatically(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid parameter', 'code' => 100]], 400)]);
        $this->enableMeta();
        $this->placeOrder();

        $e = TrackingEvent::sole();
        $this->assertSame('failed', $e->status);
        $this->assertNull($e->next_attempt_at);
        $this->assertStringContainsString('[100] Invalid parameter', $e->last_error);
    }

    public function test_test_event_code_is_sent_when_configured(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
        $this->enableMeta(['meta.test_event_code' => 'TEST12345']);
        $this->placeOrder();

        Http::assertSent(fn ($r) => $r['test_event_code'] === 'TEST12345' && $r['data'][0]['action_source'] === 'website');
        $this->assertTrue(TrackingEvent::sole()->test_mode);
    }

    public function test_events_are_never_sent_twice_once_delivered(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
        $this->enableMeta();
        $this->placeOrder();
        $e = TrackingEvent::sole();
        (new \App\Jobs\SendMetaEvent($e->id))->handle(app(\App\Services\Meta\CapiClient::class), app(\App\Support\Settings::class));
        // Re-running the job for an already-sent event does nothing (Bizmation is disabled here).
        Http::assertSentCount(1);
        $this->assertSame(1, $e->fresh()->attempts);
    }
}
