<?php

/*
| Defaults for admin-editable settings. Values saved from the admin panel
| (settings table) override these. Secrets may also come from .env so they
| never need to live in the database.
*/

return [
    // Keys whose values are encrypted at rest and never rendered back to the browser.
    'secret_keys' => [
        'meta.access_token',
        'bizmation.access_token',
        'tester.key',
    ],

    'defaults' => [
        // General
        'store.name' => 'Hedaaya',
        'store.brand' => 'HH Scalp',
        'store.phone' => env('STORE_PHONE', '+8801335126277'),
        'store.whatsapp' => env('STORE_WHATSAPP', '8801335126277'),
        'store.email' => '',
        'store.address' => 'Dhaka, Bangladesh',
        'store.facebook_url' => env('STORE_FACEBOOK_URL', 'https://www.facebook.com/hedaayabd/'),
        'store.messenger_url' => env('STORE_MESSENGER_URL', 'https://m.me/hairhimayat'),
        'store.currency' => 'BDT',
        'store.currency_symbol' => '৳',
        'store.country_code' => 'bd', // ISO-3166 alpha-2; sent to Meta as hashed `country`
        'store.default_product_id' => null,
        'store.logo' => '/images/logo.webp',

        // Delivery
        'delivery.charge' => (float) env('DELIVERY_CHARGE', 0),
        'delivery.label' => 'সারা বাংলাদেশে হোম ডেলিভারি',
        'delivery.info' => "অর্ডার করার পর আমাদের প্রতিনিধি ফোন করে অর্ডার কনফার্ম করবেন।\nপণ্য হাতে পেয়ে দেখে তারপর মূল্য পরিশোধ করুন (ক্যাশ অন ডেলিভারি)।",

        // Checkout form (name, phone, address are always required: Bizmation requires them)
        'checkout.label_name' => 'আপনার নাম',
        'checkout.label_phone' => 'মোবাইল নম্বর',
        'checkout.label_address' => 'সম্পূর্ণ ঠিকানা',
        'checkout.placeholder_name' => 'যেমন: মোঃ রহিম উদ্দিন',
        'checkout.placeholder_phone' => '01XXXXXXXXX',
        'checkout.placeholder_address' => 'বাসা/রোড, এলাকা, থানা, জেলা',
        'checkout.submit_text' => 'অর্ডার কনফার্ম করুন',
        'checkout.show_note' => false,
        'tester.key' => env('TESTER_KEY', ''), // team test link: /?tester=KEY (no 24 h order limit)
        'checkout.capture_abandoned' => (bool) env('CAPTURE_INCOMPLETE_ORDERS', true), // send incomplete checkouts to Bizmation as failed orders

        // Policies (plain text / simple line breaks)
        'policy.privacy' => '',
        'policy.terms' => '',
        'policy.refund' => '',

        // Meta
        'meta.enabled' => (bool) env('META_ENABLED', false),
        'meta.pixel_id' => env('META_PIXEL_ID', ''),
        'meta.access_token' => env('META_ACCESS_TOKEN', ''),
        'meta.test_event_code' => env('META_TEST_EVENT_CODE', ''),
        'meta.graph_version' => env('META_GRAPH_VERSION', 'v24.0'),
        'meta.browser_enabled' => true,
        'meta.server_enabled' => true,
        'meta.event.PageView' => true,
        'meta.event.ViewContent' => true,
        'meta.event.AddToCart' => true,
        'meta.event.InitiateCheckout' => true,
        'meta.event.Purchase' => true,
        'meta.event.ReturningVisitor' => true,
        'meta.event.SectionView' => true,
        'meta.event.VideoProgress' => true,
        'meta.event.CTAClick' => true,
        'meta.event.IncompleteOrder' => true,

        // Microsoft Clarity
        'clarity.enabled' => (bool) env('CLARITY_ENABLED', false),
        'clarity.project_id' => env('CLARITY_PROJECT_ID', ''),

        // Consent: off = no banner, opt_out = tracking on until visitor declines, opt_in = nothing until visitor accepts
        'consent.mode' => env('CONSENT_MODE', 'off'),
        'consent.text' => 'আমরা অভিজ্ঞতা উন্নত করতে ও বিজ্ঞাপনের ফলাফল মাপতে কুকি ও অ্যানালিটিক্স ব্যবহার করি।',

        // Bizmation
        'bizmation.enabled' => (bool) env('BIZMATION_ENABLED', false),
        'bizmation.access_token' => env('BIZMATION_ACCESS_TOKEN', ''),
        'bizmation.inventory_id' => env('BIZMATION_INVENTORY_ID', ''),
        'bizmation.item_type' => 'Title',
        'bizmation.check_duplicate' => 'No',
        'bizmation.timeout' => (int) env('BIZMATION_TIMEOUT', 12),
        'bizmation.send_failed_orders' => true,
    ],
];
