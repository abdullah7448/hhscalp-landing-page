<?php

namespace Tests\Feature;

use App\Models\FailedOrder;
use App\Models\Order;
use App\Models\TrackingEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake([
            'graph.facebook.com/*' => Http::response(['events_received' => 1, 'fbtrace_id' => 'x'], 200),
            'api.bizmation.io/*' => Http::response(['success' => true, 'data' => ['id' => 777]], 200),
        ]);
    }

    public function test_order_is_created_with_server_side_prices(): void
    {
        $p = $this->seedStore();
        $this->settings(['delivery.charge' => 60]);

        $res = $this->postJson('/checkout', $this->checkoutPayload($p, ['quantity' => 2, 'price' => 1, 'total' => 1, 'phone' => '+880 1712-345678']));
        $res->assertOk()->assertJsonStructure(['redirect', 'order_number']);

        $o = Order::with('items')->sole();
        $this->assertSame('2300.00', $o->subtotal);   // 1150 × 2 from DB, not the posted price
        $this->assertSame('60.00', $o->delivery_charge);
        $this->assertSame('2360.00', $o->total);
        $this->assertSame('01712345678', $o->customer_phone);
        $this->assertSame(2, $o->items->first()->quantity);
        $this->assertSame(48, strlen($o->public_token));
        $this->assertSame('/order/'.$o->public_token, parse_url($res->json('redirect'), PHP_URL_PATH));
    }

    public function test_validation_errors_create_no_order(): void
    {
        $p = $this->seedStore();
        $this->postJson('/checkout', $this->checkoutPayload($p, ['phone' => '0123', 'name' => '']))
            ->assertStatus(422)->assertJsonValidationErrors(['phone', 'name']);
        $this->assertSame(0, Order::count());
        $this->assertSame(0, TrackingEvent::count());
    }

    public function test_duplicate_submission_returns_same_order_and_one_purchase(): void
    {
        $p = $this->seedStore();
        $this->enableMeta();
        $payload = $this->checkoutPayload($p);

        $a = $this->postJson('/checkout', $payload)->assertOk()->json('redirect');
        $b = $this->postJson('/checkout', $payload)->assertOk()->json('redirect');

        $this->assertSame($a, $b);
        $this->assertSame(1, Order::count());
        $this->assertSame(1, TrackingEvent::where('event_name', 'Purchase')->count());
    }

    public function test_purchase_event_ids_match_between_browser_and_server_and_refresh_does_not_refire(): void
    {
        $p = $this->seedStore();
        $this->enableMeta();
        $redirect = $this->withUnencryptedCookie('_fbp', 'fb.1.1700000000000.987654321')
            ->postJson('/checkout', $this->checkoutPayload($p))->json('redirect');
        $order = Order::sole();

        // server copy (sent synchronously in tests)
        $event = TrackingEvent::where('event_name', 'Purchase')->sole();
        $this->assertSame('sent', $event->status);
        $this->assertSame($order->purchase_event_id, $event->event_id);
        $this->assertEquals((float) $order->total, $event->payload['custom_data']['value']);
        $this->assertSame('BDT', $event->payload['custom_data']['currency']);
        $this->assertSame('fb.1.1700000000000.987654321', $event->payload['user_data']['fbp']);
        $this->assertSame([hash('sha256', '8801712345678')], $event->payload['user_data']['ph']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'graph.facebook.com') && $r['data'][0]['event_id'] === $order->purchase_event_id
            && ! str_contains($r->url(), 'EAAtestSECRET'));

        // browser copy: rendered once, with the same event_id
        $first = $this->get($redirect)->assertOk()->assertSee($order->order_number)->getContent();
        $this->assertStringContainsString("fbq('track', 'Purchase'", $first);
        $this->assertStringContainsString($order->purchase_event_id, $first);
        $this->assertNotNull($order->fresh()->purchase_browser_rendered_at);
        $this->assertTrue($event->fresh()->browser_sent);

        // refresh: invoice still shown, no second Purchase anywhere
        $second = $this->get($redirect)->assertOk()->assertSee($order->order_number)->getContent();
        $this->assertStringNotContainsString("fbq('track', 'Purchase'", $second);
        $this->assertSame(1, Order::count());
        $this->assertSame(1, TrackingEvent::where('event_name', 'Purchase')->count());
    }

    public function test_success_page_shows_invoice_from_database(): void
    {
        $p = $this->seedStore();
        $redirect = $this->postJson('/checkout', $this->checkoutPayload($p, ['quantity' => 3]))->json('redirect');
        $o = Order::sole();
        $this->get($redirect)->assertOk()
            ->assertSee($o->order_number)->assertSee('Md Rahim Uddin')->assertSee('01712345678')
            ->assertSee('House 1, Road 2, Mirpur, Dhaka')->assertSee('৩,৪৫০') // 1150 × 3
            ->assertSee('ক্যাশ অন ডেলিভারি')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/order/'.$o->id)->assertNotFound();
    }

    public function test_works_with_meta_disabled(): void
    {
        $p = $this->seedStore();
        $redirect = $this->postJson('/checkout', $this->checkoutPayload($p))->assertOk()->json('redirect');
        $this->assertSame(0, TrackingEvent::count());
        $this->assertStringNotContainsString('fbq(', $this->get($redirect)->assertOk()->getContent());
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'facebook'));
    }

    public function test_no_purchase_when_visitor_declined_consent(): void
    {
        $p = $this->seedStore();
        $this->enableMeta(['consent.mode' => 'opt_out']);
        $this->withUnencryptedCookie('hh_consent', 'denied')->postJson('/checkout', $this->checkoutPayload($p))->assertOk();
        $this->assertFalse(Order::sole()->marketing_consent);
        $this->assertSame(0, TrackingEvent::count());
    }

    public function test_out_of_stock_records_failed_order(): void
    {
        $p = $this->seedStore();
        $p->update(['track_stock' => true, 'stock' => 0]);
        $this->postJson('/checkout', $this->checkoutPayload($p))->assertStatus(422);
        $this->assertSame(0, Order::count());
        $f = FailedOrder::sole();
        $this->assertSame('out_of_stock', $f->reason);
        $this->assertSame('01712345678', $f->customer_phone);
    }

    public function test_stock_is_decremented(): void
    {
        $p = $this->seedStore();
        $p->update(['track_stock' => true, 'stock' => 5]);
        $this->postJson('/checkout', $this->checkoutPayload($p, ['quantity' => 2]))->assertOk();
        $this->assertSame(3, $p->fresh()->stock);
    }

    public function test_checkout_is_rate_limited(): void
    {
        $p = $this->seedStore();
        for ($i = 0; $i < 8; $i++) {
            $this->postJson('/checkout', $this->checkoutPayload($p, ['phone' => 'x']));
        }
        $this->postJson('/checkout', $this->checkoutPayload($p))->assertStatus(429);
    }
}
