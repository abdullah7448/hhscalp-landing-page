<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per browser (first-party visitor ID), with running totals for the dashboard.
        Schema::create('visitors', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->unique();
            $table->string('name', 120)->nullable();
            $table->string('phone', 20)->nullable()->index();
            $table->string('address', 500)->nullable();
            $table->timestamp('identified_at')->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->string('last_session_id', 64)->nullable();
            $table->unsignedInteger('visits')->default(1);
            $table->json('first_utm')->nullable();
            $table->json('last_utm')->nullable();
            $table->string('utm_source', 150)->nullable()->index();
            $table->string('utm_content', 150)->nullable();
            $table->text('referrer')->nullable();
            $table->text('landing_url')->nullable();
            $table->boolean('has_fbclid')->default(false);
            $table->unsignedTinyInteger('max_scroll')->default(0);
            $table->string('last_section', 40)->nullable()->index();
            $table->unsignedInteger('video_seconds')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->boolean('form_started')->default(false);
            $table->string('status', 16)->default('browsing')->index(); // browsing | failed | completed
            $table->unsignedBigInteger('last_order_id')->nullable();
            $table->timestamps();
        });

        Schema::create('visitor_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visitor_id')->constrained('visitors')->cascadeOnDelete();
            $table->string('session_id', 64)->nullable();
            $table->string('type', 32)->index();
            $table->string('name', 160)->nullable();
            $table->json('data')->nullable();
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['visitor_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_events');
        Schema::dropIfExists('visitors');
    }
};
