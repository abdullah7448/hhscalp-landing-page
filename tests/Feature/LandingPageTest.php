<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_renders_hhscalp_content_and_price(): void
    {
        $this->seedStore();
        $this->get('/')->assertOk()
            ->assertSee('১৫ থেকে ৩০ দিনে ৯৯.৯৯% রেজাল্ট!')
            ->assertSee('কম্বো প্যাকেজে যা যা পাচ্ছেন')
            ->assertSee('Place Order ৳ 1,150.00')
            ->assertSee('Copyright © Hedaaya. All Rights Reserved.', false)
            ->assertSee('id="checkoutForm"', false);
    }

    public function test_order_form_has_only_name_address_phone(): void
    {
        $this->seedStore();
        $html = $this->get('/')->getContent();
        preg_match('~<form id="checkoutForm".*?</form>~s', $html, $m);
        preg_match_all('~<input[^>]+name="([^"]+)"~', $m[0], $names);
        $this->assertSame(['name', 'address', 'phone'], $names[1]);
    }

    public function test_price_comes_from_database(): void
    {
        $p = $this->seedStore();
        $this->package($p)->update(['price' => 999]);
        $this->get('/')->assertOk()->assertSee('Place Order ৳ 999.00')->assertSee('"price":999', false);
    }

    public function test_no_consent_banner_or_customer_messages(): void
    {
        $this->seedStore();
        $html = $this->get('/')->getContent();
        $this->assertStringNotContainsString('consentBar', $html);
        $this->assertStringNotContainsString('formAlert', $html);
    }

    public function test_assigns_first_party_visitor_cookie_and_captures_fbclid(): void
    {
        $this->seedStore();
        $res = $this->get('/?fbclid=IwAR1testClickId_abc&utm_source=facebook&utm_campaign=winter');
        $res->assertOk()->assertCookie('hh_vid', null, false);
        $fbc = $res->getCookie('hh_fbc', false)?->getValue();
        $this->assertMatchesRegularExpression('/^fb\.1\.\d{13}\.IwAR1testClickId_abc$/', (string) $fbc);
        $this->assertSame('facebook', session('attr.utm')['utm_source']);
    }

    public function test_invalid_fbclid_is_ignored(): void
    {
        $this->seedStore();
        $res = $this->get('/?fbclid=%3Cscript%3E');
        $this->assertNull($res->getCookie('hh_fbc', false));
        $this->assertNull(session('attr.fbc'));
    }

    public function test_tracking_disabled_renders_no_pixel_or_clarity(): void
    {
        $this->seedStore();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('"pixelId":null', $html);
        $this->assertStringContainsString('"clarityId":null', $html);
    }

    public function test_tracking_enabled_exposes_only_public_ids(): void
    {
        $this->seedStore();
        $this->enableMeta();
        $this->enableBizmation();
        $this->settings(['clarity.enabled' => true, 'clarity.project_id' => 'abc123xyz']);
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('"pixelId":"123456789012345"', $html);
        $this->assertStringContainsString('"clarityId":"abc123xyz"', $html);
        $this->assertStringNotContainsString('EAAtestSECRETtoken', $html, 'CAPI token must never reach the browser');
        $this->assertStringNotContainsString('biz-SECRET', $html, 'Bizmation token must never reach the browser');
        $this->assertStringContainsString('data-clarity-mask="true"', $html, 'checkout form must be masked in Clarity');
    }

    public function test_inactive_product_gives_404(): void
    {
        $p = $this->seedStore();
        $p->update(['is_active' => false]);
        $this->get('/')->assertNotFound();
    }
}
