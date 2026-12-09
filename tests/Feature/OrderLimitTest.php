<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Support\OrderGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderLimitTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'tester-key-0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_one_order_per_browser_per_24_hours(): void
    {
        $p = $this->seedStore();
        $payload = $this->checkoutPayload($p);
        $res = $this->postJson('/checkout', $payload)->assertOk();
        $token = $res->getCookie(OrderGuard::ORDERED)?->getValue();
        $this->assertSame(Order::sole()->public_token, $token);

        // the landing page shows "already ordered" instead of the form
        $this->withCookie(OrderGuard::ORDERED, $token)->get('/')->assertOk()
            ->assertSee('আপনি অর্ডার করেছেন!')->assertSee(Order::sole()->order_number)->assertDontSee('id="checkoutForm"', false);

        // a retry of the same submit still returns the same order
        $this->withCookie(OrderGuard::ORDERED, $token)->postJson('/checkout', $payload)->assertOk();
        // a new order is refused
        $this->withCookie(OrderGuard::ORDERED, $token)->postJson('/checkout', $this->checkoutPayload($p))
            ->assertStatus(409)->assertJson(['already_ordered' => true]);
        $this->assertSame(1, Order::count());

        // after 24 hours the form is back
        $this->travel(25)->hours();
        $this->withCookie(OrderGuard::ORDERED, $token)->get('/')->assertSee('id="checkoutForm"', false);
        $this->withCookie(OrderGuard::ORDERED, $token)->postJson('/checkout', $this->checkoutPayload($p))->assertOk();
    }

    public function test_tester_link_lifts_the_limit(): void
    {
        $p = $this->seedStore();
        $this->settings(['tester.key' => self::KEY]);
        $token = $this->postJson('/checkout', $this->checkoutPayload($p))->getCookie(OrderGuard::ORDERED)->getValue();

        $res = $this->get('/?tester='.self::KEY)->assertRedirect(url('/'));
        $tester = $res->getCookie(OrderGuard::TESTER)?->getValue();
        $this->assertNotEmpty($tester);

        $this->withCookie(OrderGuard::ORDERED, $token)->withCookie(OrderGuard::TESTER, $tester)
            ->get('/')->assertSee('id="checkoutForm"', false)->assertSee('Tester mode');
        $again = $this->withCookie(OrderGuard::ORDERED, $token)->withCookie(OrderGuard::TESTER, $tester)
            ->postJson('/checkout', $this->checkoutPayload($p))->assertOk();
        $this->assertNull($again->getCookie(OrderGuard::ORDERED), 'testers are never limited');
        $this->assertSame(2, Order::count());
    }

    public function test_wrong_or_missing_tester_key_does_nothing(): void
    {
        $this->seedStore();
        $this->assertNull($this->get('/?tester=wrong')->assertRedirect(url('/'))->getCookie(OrderGuard::TESTER));
        $this->settings(['tester.key' => '']);
        $this->assertNull($this->get('/?tester=')->getCookie(OrderGuard::TESTER));
    }

    public function test_changing_the_key_ends_old_tester_sessions(): void
    {
        $this->seedStore();
        $this->settings(['tester.key' => self::KEY]);
        $tester = $this->get('/?tester='.self::KEY)->getCookie(OrderGuard::TESTER)->getValue();
        $this->settings(['tester.key' => 'another-key-0123456789abcdef']);
        $this->withCookie(OrderGuard::TESTER, $tester)->get('/')->assertDontSee('Tester mode');
    }

    public function test_address_of_five_characters_is_enough_and_errors_are_in_bengali(): void
    {
        $p = $this->seedStore();
        $this->postJson('/checkout', $this->checkoutPayload($p, ['address' => 'Dhaka']))->assertOk();
        $this->postJson('/checkout', $this->checkoutPayload($p, ['address' => 'abc', 'phone' => '0171']))
            ->assertStatus(422)
            ->assertJsonPath('errors.address.0', 'অনুগ্রহ করে আপনার ঠিকানা লিখুন (এলাকা, থানা, জেলা)।')
            ->assertJsonPath('errors.phone.0', 'সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন (যেমন 01712345678)।');
    }

    public function test_bangla_phone_with_country_code_is_saved_normalized(): void
    {
        $p = $this->seedStore();
        $this->postJson('/checkout', $this->checkoutPayload($p, ['phone' => '+৮৮০ ১৭১২-৩৪৫ ৬৭৮']))->assertOk();
        $this->assertSame('01712345678', Order::sole()->customer_phone);
    }
}
