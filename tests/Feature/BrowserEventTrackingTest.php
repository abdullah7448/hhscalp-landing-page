<?php

namespace Tests\Feature;

use App\Models\TrackingEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BrowserEventTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
    }

    private function event(array $over = []): array
    {
        $p = \App\Models\Product::firstOrFail();

        return $over + [
            'event_name' => 'ViewContent',
            'event_id' => 'viewcontent.11111111-2222-4333-8444-555555555555',
            'source_url' => 'http://localhost/?utm_source=fb',
            'product_id' => $p->id,
            'package_id' => $p->packages()->first()->id,
            'quantity' => 1,
        ];
    }

    public function test_browser_event_is_forwarded_with_same_event_id_and_db_prices(): void
    {
        $this->seedStore();
        $this->enableMeta();

        $this->withUnencryptedCookie('_fbp', 'fb.1.1700000000000.1111')
            ->withUnencryptedCookie('_fbc', 'fb.1.1700000000000.IwAR_click')
            ->postJson('/t/event', $this->event())->assertOk()->assertJson(['queued' => true]);

        $e = TrackingEvent::sole();
        $this->assertSame('viewcontent.11111111-2222-4333-8444-555555555555', $e->event_id);
        $this->assertSame('sent', $e->status);
        $this->assertTrue($e->browser_sent);
        $this->assertEquals(1150, $e->payload['custom_data']['value']);
        $this->assertSame(['HSCC'], $e->payload['custom_data']['content_ids']);
        $this->assertSame('product', $e->payload['custom_data']['content_type']);
        $this->assertSame('fb.1.1700000000000.1111', $e->payload['user_data']['fbp']);
        $this->assertSame('fb.1.1700000000000.IwAR_click', $e->payload['user_data']['fbc']);
        $this->assertArrayHasKey('client_ip_address', $e->payload['user_data']);
        $this->assertArrayHasKey('country', $e->payload['user_data']);
    }

    public function test_duplicate_event_id_is_stored_once(): void
    {
        $this->seedStore();
        $this->enableMeta();
        $this->postJson('/t/event', $this->event())->assertJson(['queued' => true]);
        $this->postJson('/t/event', $this->event())->assertJson(['queued' => false]);
        $this->assertSame(1, TrackingEvent::count());
        Http::assertSentCount(1);
    }

    public function test_purchase_cannot_be_created_from_the_browser(): void
    {
        $this->seedStore();
        $this->enableMeta();
        $this->postJson('/t/event', $this->event(['event_name' => 'Purchase']))->assertStatus(422);
        $this->assertSame(0, TrackingEvent::count());
    }

    public function test_foreign_source_url_rejected(): void
    {
        $this->seedStore();
        $this->enableMeta();
        $this->postJson('/t/event', $this->event(['source_url' => 'https://evil.example/']))->assertStatus(422);
        $this->assertSame(0, TrackingEvent::count());
    }

    public function test_consent_denied_or_event_disabled_sends_nothing(): void
    {
        $this->seedStore();
        $this->enableMeta(['meta.event.AddToCart' => false, 'consent.mode' => 'opt_out']);
        $this->withUnencryptedCookie('hh_consent', 'denied')->postJson('/t/event', $this->event())->assertJson(['queued' => false]);
        $this->postJson('/t/event', $this->event(['event_name' => 'AddToCart']))->assertJson(['queued' => false]);
        $this->assertSame(0, TrackingEvent::count());
    }

    public function test_opt_in_mode_requires_explicit_consent(): void
    {
        $this->seedStore();
        $this->enableMeta(['consent.mode' => 'opt_in']);
        $this->postJson('/t/event', $this->event())->assertJson(['queued' => false]);
        $this->withUnencryptedCookie('hh_consent', 'granted')->postJson('/t/event', $this->event())->assertJson(['queued' => true]);
    }

    public function test_server_disabled_records_skipped_without_calling_meta(): void
    {
        $this->seedStore();
        $this->enableMeta(['meta.server_enabled' => false]);
        $this->postJson('/t/event', $this->event(['event_name' => 'PageView']))->assertOk();
        $this->assertSame('skipped', TrackingEvent::sole()->status);
        Http::assertNothingSent();
    }
}
