<?php

namespace Tests\Feature;

use App\Models\FailedOrder;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class VisitorTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const VID = '0b6c2f0e-2a52-4d3a-9b5e-6f0d1d2c3b4a';

    private const SESSION = '11111111-2222-4333-8444-555555555555';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function batch(array $over = []): array
    {
        return $over + [
            'visitor_id' => self::VID,
            'session_id' => self::SESSION,
            'events' => [
                ['type' => 'visit', 'name' => null, 'data' => ['page' => '/', 'returning' => false], 't' => now()->getTimestampMs()],
                ['type' => 'click', 'name' => 'অর্ডার করুন', 'data' => ['cta' => 'hero', 'opens_form' => true, 'section' => 'hero']],
                ['type' => 'section', 'name' => 'videos', 'data' => null],
                ['type' => 'video', 'name' => 'milestone', 'data' => ['video' => 'abc123', 'percent' => 25, 'watched' => 40]],
                ['type' => 'scroll', 'name' => '50', 'data' => ['percent' => 50]],
            ],
            'summary' => ['max_scroll' => 62, 'last_section' => 'videos'],
        ];
    }

    private function sendBatch(array $over = [])
    {
        return $this->withUnencryptedCookie('hh_vid', self::VID)->postJson('/t/b?utm_source=facebook', $this->batch($over));
    }

    public function test_behaviour_batch_creates_visitor_events_and_totals(): void
    {
        $this->seedStore();
        $this->sendBatch()->assertOk()->assertJson(['ok' => true]);

        $v = Visitor::sole();
        $this->assertSame(self::VID, $v->uuid);
        $this->assertSame(1, $v->visits);
        $this->assertSame(1, $v->clicks);
        $this->assertSame(40, $v->video_seconds);
        $this->assertSame(62, $v->max_scroll);
        $this->assertSame('videos', $v->last_section);
        $this->assertSame('browsing', $v->status);
        $this->assertSame(5, $v->events()->count());
        $this->assertSame('অর্ডার করুন', $v->last_click);
        $this->assertSame('hero', $v->last_click_section);
        $this->assertNotNull($v->last_click_at);

        // same session again: no new visit; a later session counts as a return visit
        $this->sendBatch(['events' => [['type' => 'scroll', 'name' => '75', 'data' => ['percent' => 75]]], 'summary' => ['max_scroll' => 80]])->assertOk();
        $this->assertSame(1, $v->fresh()->visits);
        $this->sendBatch(['session_id' => 'aaaaaaaa-2222-4333-8444-555555555555', 'events' => [['type' => 'visit']], 'summary' => ['max_scroll' => 10]])->assertOk();
        $v->refresh();
        $this->assertSame(2, $v->visits);
        $this->assertTrue($v->isReturning());
        $this->assertSame(80, $v->max_scroll); // max is kept
    }

    public function test_identity_is_saved_and_invalid_values_ignored(): void
    {
        $this->seedStore();
        $this->sendBatch(['identity' => ['name' => 'Karim', 'phone' => '০১৮১২-৩৪৫৬৭৮', 'address' => 'Uttara, Dhaka']])->assertOk();
        $v = Visitor::sole();
        $this->assertSame('Karim', $v->name);
        $this->assertSame('01812345678', $v->phone);
        $this->assertNotNull($v->identified_at);

        $this->sendBatch(['identity' => ['name' => '', 'phone' => '123']])->assertOk();
        $this->assertSame('01812345678', $v->fresh()->phone);
    }

    public function test_ad_url_parameters_are_kept_with_the_visitor(): void
    {
        $this->seedStore();
        $this->withUnencryptedCookie('hh_vid', self::VID)
            ->get('/?utm_source=facebook&utm_campaign=winter&ad_id=120200000001&ad_name=Video+Ad+1&adset_name=Dhaka+25-45')->assertOk();
        $this->sendBatch()->assertOk();

        $v = Visitor::sole();
        $this->assertSame('Video Ad 1', $v->adLabel());
        $this->assertSame('winter', $v->campaignLabel());
        $this->assertSame('120200000001', $v->last_utm['ad_id']);
        $this->assertStringContainsString('ad_name=Video', $v->landing_url);
        $this->assertSame('Dhaka 25-45', $v->events()->where('type', 'visit')->sole()->data['utm']['adset_name']);
    }

    public function test_time_on_site_per_video_and_section_times_add_up(): void
    {
        $this->seedStore();
        $pv = "aaaa1111-2222-4333-8444-555555555555";
        $video = fn ($w, $p) => ["type" => "video", "name" => "progress", "data" => ["video" => "abc123", "title" => "Hero ভিডিও", "watched" => $w, "percent" => $p]];
        $this->sendBatch(["events" => [$video(30, 20), ["type" => "section_time", "data" => ["hero" => 40, "videos" => 15, "bogus" => 99]]], "summary" => ["pv" => $pv, "active" => 50]])->assertOk();
        // same page view later: only the extra seconds count; a stale (smaller) total adds nothing
        $this->sendBatch(["events" => [$video(20, 60), ["type" => "video", "name" => "pause", "data" => ["video" => "xyz789", "watched" => 5, "percent" => 10]]], "summary" => ["pv" => $pv, "active" => 80]])->assertOk();
        $this->sendBatch(["events" => [["type" => "section_time", "data" => ["hero" => 5]]], "summary" => ["pv" => $pv, "active" => 70]])->assertOk();
        // new page view starts its own counter
        $this->sendBatch(["events" => [], "summary" => ["pv" => "bbbb1111-2222-4333-8444-555555555555", "active" => 12]])->assertOk();

        $v = Visitor::sole();
        $this->assertSame(92, $v->time_spent);
        $this->assertSame(55, $v->video_seconds);
        $vids = $v->videos();
        $this->assertSame(["id" => "abc123", "title" => "Hero ভিডিও", "seconds" => 50, "percent" => 60], $vids[0]);
        $this->assertSame("xyz789", $vids[1]["id"]);
        $this->assertSame(["hero" => 45, "videos" => 15], $v->sectionTimes());
        $this->assertSame("1:32", $v->timeOnSite());
    }

    public function test_campaign_and_content_are_kept_and_filterable(): void
    {
        $this->seedStore();
        $this->withUnencryptedCookie("hh_vid", self::VID)->get("/?utm_source=facebook&utm_campaign=Winter+Sale&utm_content=Video+Ad+1")->assertOk();
        $this->sendBatch()->assertOk();
        $v = Visitor::sole();
        $this->assertSame("Winter Sale", $v->utm_campaign);
        $this->assertSame("Video Ad 1", $v->utm_content);

        $u = User::factory()->create();
        $u->forceFill(["is_admin" => true])->save();
        $this->actingAs($u);
        $this->get("/admin/visitors")->assertOk()->assertSee("Facebook campaign &amp; content performance", false)->assertSee("Winter Sale");
        $this->get("/admin/visitors?campaign=Winter+Sale&content=Video+Ad+1&sort=time")->assertOk()->assertSee("#0b6c2f", false);
        $this->get("/admin/visitors?campaign=Other")->assertOk()->assertDontSee("#0b6c2f", false);
        $this->getJson("/admin/visitors/".$v->id, ["X-Requested-With" => "XMLHttpRequest"])->assertOk()->assertSee("Winter Sale")->assertSee("Video Ad 1")->assertSee("Time on site");
    }

    public function test_order_identifies_visitor_and_links_other_devices(): void
    {
        $p = $this->seedStore();
        $this->sendBatch()->assertOk();
        $other = "cccccccc-2222-4333-8444-555555555555";
        $this->withUnencryptedCookie("hh_vid", $other)->postJson("/t/b", $this->batch(["visitor_id" => $other, "identity" => ["phone" => "01712345678"]]))->assertOk();
        $this->withUnencryptedCookie("hh_vid", self::VID)->postJson("/checkout", $this->checkoutPayload($p))->assertOk();

        $v = Visitor::where("uuid", self::VID)->sole();
        $this->assertSame("Md Rahim Uddin", $v->name);
        $this->assertSame("01712345678", $v->phone);
        $this->assertSame([$other], $v->sameCustomer()->pluck("uuid")->all());
    }
    public function test_unknown_event_types_are_rejected(): void
    {
        $this->seedStore();
        $this->sendBatch(['events' => [['type' => 'keystrokes', 'data' => ['x' => 1]]]])->assertStatus(422);
        $this->assertSame(0, Visitor::count());
    }

    public function test_order_marks_visitor_completed_and_bizmation_gets_no_tracking_data(): void
    {
        Http::fake(['api.bizmation.io/*' => Http::response(['success' => true, 'data' => ['id' => 5]], 200)]);
        $p = $this->seedStore();
        $this->enableBizmation();
        $this->sendBatch()->assertOk();

        $this->withUnencryptedCookie('hh_vid', self::VID)->postJson('/checkout', $this->checkoutPayload($p))->assertOk();

        $v = Visitor::sole();
        $this->assertSame('completed', $v->status);
        $this->assertSame('01712345678', $v->phone);
        $this->assertTrue($v->events()->where('type', 'order')->exists());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'orders/store') && $r['note'] === 'Web order '.\App\Models\Order::sole()->order_number);
    }

    public function test_failed_orders_are_deduplicated_per_phone_for_24_hours(): void
    {
        $this->seedStore();
        $send = fn () => $this->withUnencryptedCookie('hh_vid', self::VID)->postJson('/checkout/incomplete', [
            'draft_key' => (string) Str::uuid(), 'name' => 'Karim', 'phone' => '01812345678', 'address' => 'Uttara, Dhaka',
        ])->assertOk();

        $send();
        $send(); // returning visitor leaves again with a new draft
        $this->assertSame(1, FailedOrder::count());
        $this->assertSame('failed', Visitor::sole()->status);

        $this->travel(25)->hours();
        $send();
        $this->assertSame(2, FailedOrder::count());
    }

    public function test_custom_meta_event_carries_known_customer_data(): void
    {
        $this->seedStore();
        $this->enableMeta();
        $this->sendBatch(['identity' => ['name' => 'Karim Mia', 'phone' => '01812345678']])->assertOk();

        $this->withUnencryptedCookie('hh_vid', self::VID)->postJson('/t/event', [
            'event_name' => 'VideoProgress', 'event_id' => 'videoprogress.'.Str::uuid(),
            'source_url' => url('/'), 'params' => ['video_id' => 'abc123', 'percent' => 50],
        ])->assertOk();

        $e = TrackingEvent::sole();
        $this->assertSame('VideoProgress', $e->event_name);
        $this->assertSame(50, $e->payload['custom_data']['percent']);
        $this->assertSame(hash('sha256', '8801812345678'), $e->payload['user_data']['ph'][0] ?? $e->payload['user_data']['ph']);
        $this->assertArrayHasKey('external_id', $e->payload['user_data']);
    }

    public function test_landing_page_has_sections_ctas_and_tracker(): void
    {
        $this->seedStore();
        $html = $this->get('/')->assertOk()->getContent();
        foreach (array_keys(Visitor::SECTIONS) as $key) {
            $this->assertStringContainsString('data-section="'.$key.'"', $html, $key);
        }
        foreach (['symptoms', 'videos', 'reviews', 'certs', 'contact'] as $cta) {
            $this->assertStringContainsString('data-order-cta="'.$cta.'"', $html, $cta);
        }
        $this->assertStringContainsString('js/tracker.js', $html);
        $this->assertStringContainsString('"behaviorEndpoint"', $html);
    }

    public function test_admin_dashboard_timeline_filters_and_export(): void
    {
        $this->seedStore();
        $this->sendBatch(['identity' => ['name' => 'Karim', 'phone' => '01812345678']])->assertOk();
        $this->withUnencryptedCookie('hh_vid', 'ffffffff-2222-4333-8444-555555555555')
            ->postJson('/t/b', $this->batch(['visitor_id' => 'ffffffff-2222-4333-8444-555555555555', 'summary' => ['last_section' => 'hero']]))->assertOk();

        $this->get('/admin/visitors')->assertRedirect(route('admin.login'));
        $u = User::factory()->create();
        $u->forceFill(['is_admin' => true])->save();
        $this->actingAs($u);

        $this->get('/admin/visitors')->assertOk()->assertSee('Karim')->assertSee('#ffffff', false);
        $this->get('/admin/visitors?who=identified')->assertOk()->assertSee('Karim')->assertDontSee('#ffffff');
        $this->get('/admin/visitors?section=hero')->assertOk()->assertDontSee('01812345678');
        $this->get('/admin/visitors?video=1')->assertOk()->assertSee('Karim');

        $v = Visitor::where('uuid', self::VID)->sole();
        $this->getJson('/admin/visitors/'.$v->id, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('abc123');
        $this->get('/admin/visitors/'.$v->id)->assertOk()->assertSee('Karim');

        $csv = $this->get('/admin/visitors/export?who=identified')->assertOk()->streamedContent();
        $this->assertStringContainsString('8801812345678', $csv);
        $this->assertStringNotContainsString('ffffffff', $csv);
    }
}
