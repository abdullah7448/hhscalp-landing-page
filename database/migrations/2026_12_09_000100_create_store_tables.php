<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('password');
        });

        // Key/value settings. Secrets are stored encrypted (is_encrypted = true).
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('sku')->nullable()->unique();
            $table->string('short_description', 500)->nullable();
            $table->longText('description')->nullable();
            $table->decimal('regular_price', 10, 2);
            $table->decimal('sale_price', 10, 2)->nullable();
            $table->boolean('track_stock')->default(false);
            $table->integer('stock')->default(0);
            $table->unsignedSmallInteger('max_quantity')->default(10);
            $table->string('main_image')->nullable();
            $table->json('gallery')->nullable();
            $table->json('benefits')->nullable();     // [{title, text}]
            $table->json('ingredients')->nullable();  // [string]
            $table->json('components')->nullable();   // [{name, note}]
            $table->json('usage_steps')->nullable();  // [{title, text}]
            $table->json('landing')->nullable();      // headlines, CTA text, section toggles
            $table->string('bizmation_title')->nullable(); // product_title sent to Bizmation
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->string('og_image')->nullable();
            $table->boolean('is_active')->default(false); // published
            $table->timestamps();
        });

        Schema::create('product_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('badge')->nullable();
            $table->unsignedSmallInteger('units')->default(1); // units of the product per package (stock)
            $table->decimal('price', 10, 2);
            $table->decimal('regular_price', 10, 2)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('question');
            $table->text('answer');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('testimonials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('location')->nullable();
            $table->unsignedTinyInteger('rating')->default(5);
            $table->text('body');
            $table->string('image')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 32)->unique();
            $table->string('public_token', 64)->unique();      // used in success-page URL
            $table->string('idempotency_key', 64)->unique();   // prevents double submissions
            $table->string('status', 20)->default('pending')->index();
            $table->string('customer_name');
            $table->string('customer_phone', 20)->index();
            $table->text('customer_address');
            $table->text('note')->nullable();
            $table->decimal('subtotal', 10, 2);
            $table->decimal('delivery_charge', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->string('currency', 3)->default('BDT');
            $table->string('payment_method', 20)->default('cod');
            $table->string('payment_status', 20)->default('unpaid');
            // attribution / matching (no raw third-party data)
            $table->string('visitor_id', 64)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('fbp')->nullable();
            $table->string('fbc')->nullable();
            $table->json('utm')->nullable();
            $table->text('landing_url')->nullable();
            $table->text('referrer')->nullable();
            $table->boolean('marketing_consent')->default(true);
            // Meta
            $table->string('purchase_event_id', 64)->unique();
            $table->timestamp('purchase_browser_rendered_at')->nullable();
            // Bizmation
            $table->string('bizmation_status', 20)->default('pending')->index(); // pending|syncing|synced|failed|uncertain|disabled
            $table->string('bizmation_order_id')->nullable();
            $table->unsignedSmallInteger('bizmation_attempts')->default(0);
            $table->text('bizmation_last_error')->nullable();
            $table->timestamp('bizmation_synced_at')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->string('package_name')->nullable();
            $table->string('image')->nullable();
            $table->unsignedSmallInteger('units')->default(1);
            $table->unsignedSmallInteger('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('regular_unit_price', 10, 2)->nullable();
            $table->decimal('line_total', 10, 2);
            $table->timestamps();
        });

        // Incomplete / failed checkouts (abandoned drafts, server-side failures).
        Schema::create('failed_orders', function (Blueprint $table) {
            $table->id();
            $table->string('draft_key', 64)->unique();
            $table->string('reason', 40)->index(); // abandoned|out_of_stock|server_error|invalid_package
            $table->text('reason_detail')->nullable();
            $table->string('customer_name');
            $table->string('customer_phone', 20)->index();
            $table->text('customer_address');
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name')->nullable();
            $table->string('package_name')->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->decimal('delivery_charge', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->string('visitor_id', 64)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('fbp')->nullable();
            $table->string('fbc')->nullable();
            $table->json('utm')->nullable();
            $table->text('landing_url')->nullable();
            $table->foreignId('converted_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('bizmation_status', 20)->default('pending')->index();
            $table->string('bizmation_reference')->nullable();
            $table->unsignedSmallInteger('bizmation_attempts')->default(0);
            $table->text('bizmation_last_error')->nullable();
            $table->timestamp('bizmation_synced_at')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        // Every outbound Bizmation call (token never stored).
        Schema::create('bizmation_logs', function (Blueprint $table) {
            $table->id();
            $table->morphs('loggable');
            $table->string('endpoint');
            $table->json('request_payload')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->longText('response_body')->nullable();
            $table->string('outcome', 20); // success|failed|uncertain|connection_error
            $table->text('error')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('bizmation_logs');
        Schema::dropIfExists('failed_orders');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('testimonials');
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('product_packages');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('settings');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_admin'));
    }
};
