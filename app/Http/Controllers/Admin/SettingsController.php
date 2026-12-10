<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use Illuminate\Http\Request;

/** Meta, Clarity and Bizmation settings. Saved values override .env. */
class SettingsController extends Controller
{
    public const EVENTS = ['PageView', 'ViewContent', 'AddToCart', 'InitiateCheckout', 'Purchase', 'ReturningVisitor', 'SectionView', 'VideoProgress', 'CTAClick', 'IncompleteOrder'];

    private const SECRETS = ['meta.access_token', 'bizmation.access_token'];

    public function edit(Settings $settings)
    {
        return view('admin.settings', ['s' => $settings, 'events' => self::EVENTS]);
    }

    public function update(Request $request, Settings $settings)
    {
        $v = $request->validate([
            'meta_pixel_id' => ['nullable', 'regex:/^\d{8,20}$/'],
            'meta_access_token' => ['nullable', 'string', 'max:1000'],
            'meta_test_event_code' => ['nullable', 'regex:/^[A-Za-z0-9]{3,40}$/'],
            'clarity_project_id' => ['nullable', 'regex:/^[a-z0-9]{6,20}$/'],
            'bizmation_access_token' => ['nullable', 'string', 'max:2000'],
            'bizmation_inventory_id' => ['nullable', 'regex:/^\d{1,12}$/'],
        ], [
            'meta_pixel_id.regex' => 'Pixel ID must be digits only.',
            'clarity_project_id.regex' => 'Clarity project ID looks wrong (lowercase letters and digits).',
            'bizmation_inventory_id.regex' => 'Inventory ID must be a number.',
        ]);

        $values = [
            'meta.enabled' => $request->boolean('meta_enabled'),
            'meta.browser_enabled' => $request->boolean('meta_browser_enabled'),
            'meta.server_enabled' => $request->boolean('meta_server_enabled'),
            'meta.pixel_id' => $v['meta_pixel_id'] ?? null,
            'meta.test_event_code' => $v['meta_test_event_code'] ?? null,
            'clarity.enabled' => $request->boolean('clarity_enabled'),
            'clarity.project_id' => $v['clarity_project_id'] ?? null,
            'bizmation.enabled' => $request->boolean('bizmation_enabled'),
            'checkout.capture_abandoned' => $request->boolean('capture_incomplete'),
            'bizmation.inventory_id' => $v['bizmation_inventory_id'] ?? null,
        ];
        foreach (self::EVENTS as $e) {
            $values['meta.event.'.$e] = $request->boolean('event_'.$e);
        }

        // Secrets: blank = keep the saved value; "remove" checkbox clears it.
        foreach (self::SECRETS as $key) {
            $field = str_replace('.', '_', $key);
            if ($request->boolean('clear_'.$field)) {
                $values[$key] = null;
            } elseif (($v[$field] ?? '') !== '') {
                $values[$key] = trim($v[$field]);
            }
        }

        if ($request->boolean('new_tester_key')) {
            $values['tester.key'] = \Illuminate\Support\Str::random(32);
        }

        $settings->save($values);

        return redirect()->route('admin.settings.edit')->with('ok', 'Settings saved.');
    }
}
