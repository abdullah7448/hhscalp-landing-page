<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Support\Attribution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class MarketingDataTest extends TestCase
{
    use RefreshDatabase;

    private const AD = '/?utm_source=facebook&utm_campaign=Winter+Sale&utm_content=Video+A&campaign_id=111&adset_name=Dhaka+25-45&adset_id=222&ad_name=Video+A&ad_id=333&placement=Facebook_Mobile_Feed&fbclid=IwAR0abcdefghij';

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->forceFill(['is_admin' => true])->save();

        return $u;
    }

    /** Order placed at a given time; returns it with the checkout's session forgotten. */
    private function order(array $over = []): Order
    {
        $p = \App\Models\Product::first() ?? $this->seedStore();
        $this->postJson('/checkout', $this->checkoutPayload($p, $over))->assertOk();

        return Order::latest('id')->first();
    }

    /** Tests share one app, so after-response jobs of earlier requests would run again on every request. */
    private function forgetAfterResponseJobs(): void
    {
        (fn () => $this->terminatingCallbacks = [])->call($this->app);
    }

    private function newBrowser(): void
    {
        $this->flushSession();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
    }

    public function test_order_keeps_campaign_adset_and_ad(): void
    {
        $this->seedStore();
        $this->get(self::AD)->assertOk();
        $o = $this->order();

        $this->assertSame(['facebook', 'Winter Sale', 'Dhaka 25-45', 'Video A', 'Video A', 'Facebook_Mobile_Feed'],
            [$o->ad_source, $o->ad_campaign, $o->ad_adset, $o->ad_name, $o->ad_content, $o->ad_placement]);
    }

    public function test_customer_who_returns_later_without_the_ad_link_keeps_the_campaign(): void
    {
        $this->seedStore();
        $saved = $this->get(self::AD)->assertCookie(Attribution::UTM_COOKIE)->getCookie(Attribution::UTM_COOKIE)->getValue();

        $this->newBrowser();
        $this->withCookie(Attribution::UTM_COOKIE, $saved)->get('/')->assertOk();
        $this->assertSame('Dhaka 25-45', $this->order()->ad_adset);
    }

    public function test_newer_ad_click_without_parameters_is_not_credited_to_the_old_campaign(): void
    {
        $this->seedStore();
        $this->withCookie(Attribution::UTM_COOKIE, json_encode(['utm_campaign' => 'Old']))->get('/?fbclid=IwAR0newclick12345')->assertOk();
        $o = $this->order();
        $this->assertNull($o->ad_campaign);
        $this->assertSame('facebook', $o->ad_source);
    }

    public function test_marketing_page_lists_filters_and_exports(): void
    {
        $this->seedStore();
        $this->get(self::AD);
        $a = $this->order(['name' => 'Karim Ahmed', 'phone' => '01811111111']);
        $this->newBrowser();
        $b = $this->order(['name' => 'Direct Buyer', 'phone' => '01922222222', 'address' => '=HYPERLINK("x")']);

        $this->get('/admin/marketing')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create())->get('/admin/marketing')->assertForbidden();
        $this->actingAs($this->admin());

        $this->get('/admin/marketing')->assertOk()->assertSee($a->order_number)->assertSee('01811111111')->assertSee('Winter Sale')
            ->assertSee('Dhaka 25-45')->assertSee('House 1, Road 2, Mirpur, Dhaka')->assertSee($b->order_number)
            ->assertSee('adset_name={{adset.name}}', false)->assertSee('Marketing data');
        $this->get('/admin/marketing?campaign=Winter+Sale&adset=Dhaka+25-45')->assertOk()->assertSee($a->order_number)->assertDontSee($b->order_number);
        $this->get('/admin/marketing?campaign=__none')->assertOk()->assertSee($b->order_number)->assertDontSee($a->order_number);
        $this->get('/admin/marketing?q=01811111111')->assertOk()->assertSee($a->order_number)->assertDontSee($b->order_number);
        $this->get('/admin/marketing?q[]=x&from=bad&campaign[]=y')->assertOk();

        $csv = $this->get('/admin/marketing/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Dhaka 25-45"', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_dates_are_filtered_in_bangladesh_time(): void
    {
        $this->seedStore();
        $o = $this->order();
        Order::whereKey($o->id)->update(['created_at' => '2026-12-10 20:00:00']); // UTC = 11 Dec, 2 AM in Dhaka
        $this->actingAs($this->admin());
        $this->get('/admin/marketing?from=2026-12-11&to=2026-12-11')->assertSee($o->order_number)->assertSee('11 Dec 26, 02:00 AM');
        $this->get('/admin/marketing?from=2026-12-10&to=2026-12-10')->assertDontSee($o->order_number);
    }

    public function test_migration_fills_in_older_orders(): void
    {
        $this->seedStore();
        $vid = (string) Str::uuid();
        $withUtm = $this->order();
        $later = $this->order(['phone' => '01811111111']);
        Order::whereKey($withUtm->id)->update(['utm' => json_encode(['utm_campaign' => 'C1', 'adset_name' => 'S1'])]);
        Order::whereKey($later->id)->update(['utm' => null, 'visitor_id' => $vid]);
        $v = \App\Models\Visitor::create(['uuid' => $vid]);
        $v->events()->create(['type' => 'visit', 'data' => ['utm' => ['utm_campaign' => 'C2']], 'occurred_at' => now()->subDays(3)]);

        $m = require database_path('migrations/2026_12_17_000100_add_ad_attribution_to_orders.php');
        $m->down();
        $m->up();
        $this->assertSame(['C1', 'S1'], [$withUtm->fresh()->ad_campaign, $withUtm->fresh()->ad_adset]);
        $this->assertSame('C2', $later->fresh()->ad_campaign);
    }

    public function test_browser_purchase_fires_once_even_if_the_session_flag_was_lost(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
        $this->seedStore();
        $this->enableMeta();
        $vid = (string) Str::uuid();
        $this->withUnencryptedCookie(Attribution::VISITOR_COOKIE, $vid);
        $o = $this->order();
        $url = '/order/'.$o->public_token;

        $this->flushSession();
        $this->withUnencryptedCookie(Attribution::VISITOR_COOKIE, (string) Str::uuid())->get($url)->assertOk()->assertDontSee("'Purchase'", false); // somebody else
        $this->withUnencryptedCookie(Attribution::VISITOR_COOKIE, $vid)->get($url)->assertOk()->assertSee($o->purchase_event_id, false);
        $this->get($url)->assertOk()->assertDontSee("'Purchase'", false);
    }

    public function test_undelivered_purchase_is_sent_again_with_the_same_event_id(): void
    {
        $up = false;
        Http::fake(['graph.facebook.com/*' => function () use (&$up) {
            return $up ? Http::response(['events_received' => 1], 200) : Http::response(['error' => ['message' => 'Invalid token', 'code' => 190]], 400);
        }]);
        $this->seedStore();
        $this->enableMeta();
        $this->order();
        $e = TrackingEvent::where('event_name', 'Purchase')->sole();
        $this->assertSame('failed', $e->status);

        $up = true;
        $this->forgetAfterResponseJobs();
        $this->get('/')->assertOk();
        $this->assertSame('failed', $e->fresh()->status); // too early

        $this->travel(2)->hours();
        $this->get('/')->assertOk();
        $this->assertSame('sent', $e->fresh()->status);
        $this->assertCount(1, collect(Http::recorded())->map(fn ($r) => $r[0]['data'][0]['event_id'])->unique());
    }

    public function test_old_purchase_already_counted_by_the_browser_is_not_sent_again(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
        $this->seedStore();
        $this->enableMeta();
        $this->order();
        $this->forgetAfterResponseJobs();
        $old = ['status' => 'failed', 'event_time' => now()->subDays(3), 'updated_at' => now()->subDays(3)];
        TrackingEvent::query()->update($old + ['browser_sent' => true]);
        $this->get('/')->assertOk();
        $this->assertSame('failed', TrackingEvent::sole()->status);

        Cache::flush();
        TrackingEvent::query()->update($old + ['browser_sent' => false]);
        $this->get('/')->assertOk();
        $this->assertSame('sent', TrackingEvent::sole()->status);
    }
}
