<?php

namespace Tests\Feature;

use App\Models\BizmationLog;
use App\Models\FailedOrder;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class BizmationSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_is_sent_to_documented_store_endpoint(): void
    {
        Http::fake(['api.bizmation.io/*' => Http::response(['success' => true, 'message' => 'ok', 'data' => ['id' => 98765]], 200)]);
        $p = $this->seedStore();
        $this->enableBizmation();
        $this->settings(['delivery.charge' => 70]);

        $this->withUnencryptedCookie('hh_vid', '0b6c2f0e-2a52-4d3a-9b5e-6f0d1d2c3b4a')
            ->withHeader('User-Agent', 'Mozilla/5.0 Test')
            ->postJson('/checkout', $this->checkoutPayload($p, ['quantity' => 2]))->assertOk();

        Http::assertSent(function ($r) {
            return $r->url() === 'https://api.bizmation.io/api/orders/store'
                && $r->method() === 'POST'
                && $r->hasHeader('Authorization', 'Bearer biz-SECRET-token-abc')
                && $r['uu_id'] === '0b6c2f0e-2a52-4d3a-9b5e-6f0d1d2c3b4a'
                && $r['name'] === 'Md Rahim Uddin'
                && $r['mobile_number'] === '01712345678'
                && $r['inventory_id'] === 12345
                && $r['delivery_charge'] == 70
                && $r['check_duplicate_order'] === 'No'
                && $r['user_agent'] === 'Mozilla/5.0 Test'
                && $r['order_items'][0]['type'] === 'Title'
                && $r['order_items'][0]['product_title'] === 'Scalp Care Combo -[HSCC]'
                && $r['order_items'][0]['price'] == 1150
                && $r['order_items'][0]['quantity'] === 2;
        });

        $o = Order::sole();
        $this->assertSame('synced', $o->bizmation_status);
        $this->assertSame('98765', $o->bizmation_order_id);
        $log = BizmationLog::sole();
        $this->assertSame('success', $log->outcome);
        $this->assertStringNotContainsString('biz-SECRET', json_encode($log->request_payload));
        $this->assertStringNotContainsString('01712345678', json_encode($log->request_payload), 'phone is masked in logs');
    }

    public function test_rejected_order_is_marked_failed_and_not_resent(): void
    {
        Http::fake(['api.bizmation.io/*' => Http::response(['success' => false, 'message' => 'Invalid inventory'], 422)]);
        $p = $this->seedStore();
        $this->enableBizmation();
        $payload = $this->checkoutPayload($p);
        $this->postJson('/checkout', $payload)->assertOk(); // the customer still gets the order
        $this->postJson('/checkout', $payload)->assertOk(); // double-click: same order, nothing re-sent

        $o = Order::sole();
        $this->assertSame('failed', $o->bizmation_status);
        $this->assertStringContainsString('Invalid inventory', $o->bizmation_last_error);
        Http::assertSentCount(1);
    }

    public function test_timeout_is_uncertain_and_never_resent(): void
    {
        Http::fake(['api.bizmation.io/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out after 20001 milliseconds with 0 bytes received')]);
        $p = $this->seedStore();
        $this->enableBizmation();
        $this->postJson('/checkout', $this->checkoutPayload($p))->assertOk(); // checkout still succeeds

        $this->assertSame('uncertain', Order::sole()->bizmation_status);
        $this->assertSame(1, BizmationLog::count());
    }

    public function test_connection_failure_is_marked_failed(): void
    {
        Http::fake(['api.bizmation.io/*' => fn () => throw new ConnectionException('cURL error 7: Failed to connect to api.bizmation.io port 443')]);
        $p = $this->seedStore();
        $this->enableBizmation();
        $this->postJson('/checkout', $this->checkoutPayload($p))->assertOk();
        $this->assertSame('failed', Order::sole()->bizmation_status);
        $this->assertSame('connection_error', BizmationLog::sole()->outcome);
    }

    public function test_bizmation_disabled_does_not_block_orders(): void
    {
        Http::fake();
        $p = $this->seedStore();
        $this->postJson('/checkout', $this->checkoutPayload($p))->assertOk();
        $this->assertSame('disabled', Order::sole()->bizmation_status);
        Http::assertNothingSent();
    }

    public function test_abandoned_draft_is_sent_as_failed_order_once(): void
    {
        Http::fake(['api.bizmation.io/*' => Http::response(['success' => true], 200)]);
        $p = $this->seedStore();
        $this->enableBizmation();
        $draft = [
            'draft_key' => (string) Str::uuid(), 'name' => 'Karim', 'phone' => '01812345678', 'address' => 'Uttara, Dhaka',
            'product_id' => $p->id, 'package_id' => $this->package($p)->id, 'quantity' => 1,
        ];

        $this->postJson('/checkout/incomplete', $draft)->assertOk()->assertJson(['ok' => true]);
        $this->postJson('/checkout/incomplete', $draft)->assertOk();

        $this->assertSame(1, FailedOrder::count());
        $f = FailedOrder::sole();
        $this->assertSame('abandoned', $f->reason);
        $this->assertSame('synced', $f->bizmation_status);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->url() === 'https://api.bizmation.io/api/orders/custom-ft'
            && $r['shipping_name'] === 'Karim'
            && $r['shipping_mobile_number'] === '01812345678'
            && $r['shipping_address'] === 'Uttara, Dhaka'
            && $r['inventory_id'] === 12345
            && $r['shipping_charge'] === '0'
            && $r['product_datas'][0]['selling_price'] == 1150
            && $r['product_datas'][0]['quantity'] === 1
            && ! empty($r['uid']));
    }

    public function test_draft_with_invalid_phone_is_not_sent(): void
    {
        Http::fake();
        $p = $this->seedStore();
        $this->enableBizmation();
        $this->postJson('/checkout/incomplete', ['draft_key' => (string) Str::uuid(), 'name' => 'A B', 'phone' => '123', 'address' => 'Dhaka'])
            ->assertOk()->assertJson(['ok' => false]);
        $this->assertSame(0, FailedOrder::count());
        Http::assertNothingSent();
    }

    public function test_completed_order_marks_draft_recovered(): void
    {
        Http::fake(['api.bizmation.io/*' => Http::response(['success' => true], 200)]);
        $p = $this->seedStore();
        $this->enableBizmation();
        $key = (string) Str::uuid();
        $this->postJson('/checkout/incomplete', ['draft_key' => $key, 'name' => 'Karim', 'phone' => '01812345678', 'address' => 'Uttara, Dhaka'])->assertOk();
        $this->postJson('/checkout', $this->checkoutPayload($p, ['phone' => '01812345678', 'draft_key' => $key]))->assertOk();
        $this->assertSame(Order::sole()->id, FailedOrder::sole()->converted_order_id);

        // after a real order, a later draft from the same phone is not reported as abandoned
        $this->postJson('/checkout/incomplete', ['draft_key' => (string) Str::uuid(), 'name' => 'Karim', 'phone' => '01812345678', 'address' => 'Uttara'])
            ->assertJson(['ok' => false]);
    }
}
