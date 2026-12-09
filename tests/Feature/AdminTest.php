<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\FailedOrder;
use App\Models\Product;
use App\Models\Order;
use App\Models\Setting;
use App\Support\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $u = User::factory()->create(['email' => 'admin@example.com', 'password' => 'secret-password-1']);
        $u->forceFill(['is_admin' => true])->save();

        return $u;
    }

    public function test_guests_and_non_admins_are_blocked(): void
    {
        $this->seedStore();
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/admin/orders')->assertRedirect(route('admin.login'));
        $this->get('/admin/failed-orders')->assertRedirect(route('admin.login'));

        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin/orders')->assertForbidden();
        $this->actingAs($user)->get('/admin/orders/export')->assertForbidden();
        $this->actingAs($user)->get('/admin/settings')->assertForbidden();
        $this->actingAs($user)->put('/admin/settings', ['meta_enabled' => 1])->assertForbidden();
    }

    public function test_login_only_for_admins(): void
    {
        $this->admin();
        User::factory()->create(['email' => 'user@example.com', 'password' => 'secret-password-1']);
        $this->post('/admin/login', ['email' => 'user@example.com', 'password' => 'secret-password-1'])->assertSessionHasErrors('email');
        $this->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'secret-password-1'])->assertRedirect(route('admin.dashboard'));
    }

    public function test_read_only_admin_pages_render(): void
    {
        Http::fake();
        $p = $this->seedStore();
        $this->postJson('/checkout', $this->checkoutPayload($p))->assertOk();
        $this->postJson('/checkout/incomplete', ['draft_key' => (string) Str::uuid(), 'name' => 'Karim', 'phone' => '01812345678', 'address' => 'Uttara, Dhaka']);
        $o = Order::sole();
        $f = FailedOrder::sole();
        $this->actingAs($this->admin());

        $this->get('/admin')->assertRedirect('/admin/orders');
        foreach (['/admin/orders', '/admin/orders/'.$o->id, '/admin/failed-orders', '/admin/failed-orders/'.$f->id] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/orders?q=01712345678')->assertOk()->assertSee($o->order_number);
        $this->get('/admin/orders?q=01999999999')->assertOk()->assertDontSee($o->order_number);
        $this->get('/admin/failed-orders')->assertSee('01812345678');
        $this->get('/admin/orders/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_admin_has_no_editing_routes(): void
    {
        $this->seedStore();
        $this->actingAs($this->admin());
        $this->get('/admin/tracking-events')->assertNotFound();
    }

    private function saveSettings(array $over = []): \Illuminate\Testing\TestResponse
    {
        return $this->put('/admin/settings', $over + [
            'meta_enabled' => '1', 'meta_browser_enabled' => '1', 'meta_server_enabled' => '1',
            'meta_pixel_id' => '123456789012345', 'meta_access_token' => 'EAAsuperSECRETtoken987654321',
            'event_PageView' => '1', 'event_ViewContent' => '1', 'event_AddToCart' => '1', 'event_InitiateCheckout' => '1', 'event_Purchase' => '1',
            'clarity_enabled' => '1', 'clarity_project_id' => 'abc123xyz',
            'bizmation_enabled' => '1', 'capture_incomplete' => '1', 'bizmation_access_token' => 'biz-SECRET-token-abc',
            'bizmation_inventory_id' => '12345',
        ]);
    }

    public function test_settings_saved_in_admin_are_used_and_secrets_encrypted(): void
    {
        $this->seedStore();
        $this->actingAs($this->admin());
        $this->get('/admin/settings')->assertOk();
        $this->saveSettings()->assertRedirect('/admin/settings')->assertSessionHas('ok');

        $raw = Setting::where('key', 'meta.access_token')->first();
        $this->assertTrue($raw->is_encrypted);
        $this->assertStringNotContainsString('EAAsuperSECRET', $raw->value);
        $this->assertStringNotContainsString('biz-SECRET', (string) Setting::where('key', 'bizmation.access_token')->value('value'));

        $page = $this->get('/admin/settings')->assertOk()->getContent();
        $this->assertStringNotContainsString('EAAsuperSECRETtoken', $page);
        $this->assertStringNotContainsString('biz-SECRET-token', $page);
        $this->assertStringContainsString('…4321', $page);

        // the landing page now uses the saved IDs, never the tokens
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('"pixelId":"123456789012345"', $html);
        $this->assertStringContainsString('"clarityId":"abc123xyz"', $html);
        $this->assertStringNotContainsString('EAAsuperSECRET', $html);

        // blank token field keeps the saved token; unchecking a switch turns it off
        $this->saveSettings(['meta_access_token' => '', 'clarity_enabled' => null]);
        $fresh = new Settings;
        $this->assertSame('EAAsuperSECRETtoken987654321', $fresh->get('meta.access_token'));
        $this->assertFalse($fresh->bool('clarity.enabled'));
        $this->assertSame('12345', $fresh->get('bizmation.inventory_id'));

        // "remove" clears it
        $this->saveSettings(['meta_access_token' => '', 'clear_meta_access_token' => '1']);
        $this->assertNull(Setting::where('key', 'meta.access_token')->first());
    }

    public function test_settings_validation(): void
    {
        $this->seedStore();
        $this->actingAs($this->admin());
        $this->saveSettings(['meta_pixel_id' => 'abc', 'bizmation_inventory_id' => 'x1'])
            ->assertSessionHasErrors(['meta_pixel_id', 'bizmation_inventory_id']);
        $this->assertSame(0, Setting::count());
    }

    public function test_category_and_product_crud_feeds_landing_page_and_meta(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
        $p = $this->seedStore();
        $this->actingAs($this->admin());
        foreach (['/admin/products', '/admin/products/create', '/admin/products/'.$p->id.'/edit', '/admin/categories', '/admin/categories/create'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->post('/admin/categories', ['name' => 'Hair Care', 'is_active' => '1'])->assertRedirect('/admin/categories');
        $cat = Category::where('name', 'Hair Care')->sole();

        $this->put('/admin/products/'.$p->id, [
            'name' => 'Scalp Care Combo Pro', 'sku' => 'HSCC-PRO', 'category_id' => $cat->id,
            'regular_price' => 3530, 'sale_price' => 990, 'max_quantity' => 5, 'is_active' => '1', 'on_landing' => '1',
        ])->assertRedirect('/admin/products');

        $p->refresh();
        $this->assertSame('990.00', $this->package($p)->price);
        $this->assertSame('3530.00', $this->package($p)->regular_price);
        $this->get('/')->assertOk()->assertSee('Place Order ৳ 990.00')->assertSee('Scalp Care Combo Pro')
            ->assertSee('"contentId":"HSCC-PRO"', false)->assertSee('"category":"Hair Care"', false);

        // the order is charged the new price and Meta receives name, ID and category
        $this->enableMeta();
        $this->postJson('/checkout', $this->checkoutPayload($p))->assertOk();
        $this->assertSame('990.00', Order::sole()->total);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'graph.facebook.com')
            && ($d = $r['data'])
            && $d[0]['custom_data']['content_ids'] === ['HSCC-PRO']
            && $d[0]['custom_data']['content_name'] === 'Scalp Care Combo Pro'
            && $d[0]['custom_data']['content_category'] === 'Hair Care');
    }

    public function test_new_product_can_be_put_on_landing_page_and_old_one_deleted(): void
    {
        $old = $this->seedStore();
        $this->actingAs($this->admin());
        $this->post('/admin/products', ['name' => 'New Oil', 'sku' => 'OIL1', 'regular_price' => 800, 'is_active' => '1', 'on_landing' => '1'])
            ->assertRedirect('/admin/products');
        $new = Product::where('sku', 'OIL1')->sole();
        $this->get('/')->assertOk()->assertSee('Place Order ৳ 800.00');

        $this->delete('/admin/products/'.$new->id)->assertSessionHas('error'); // on landing: refused
        $this->delete('/admin/products/'.$old->id)->assertSessionHas('ok');
        $this->assertNull(Product::find($old->id));
    }

    public function test_product_validation(): void
    {
        $p = $this->seedStore();
        $this->actingAs($this->admin());
        $this->put('/admin/products/'.$p->id, ['name' => '', 'regular_price' => 100, 'sale_price' => 200, 'sku' => 'bad id!'])
            ->assertSessionHasErrors(['name', 'sale_price', 'sku']);
    }
}
