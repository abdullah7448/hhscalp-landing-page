<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Meta CAPI outbox + log. One row per (event_name, event_id).
        Schema::create('tracking_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_name', 40)->index();
            $table->string('event_id', 64);
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20)->default('server'); // origin of the trigger: browser|server
            $table->boolean('browser_sent')->default(false); // browser pixel copy reported/rendered
            $table->string('status', 20)->default('pending')->index(); // pending|sending|sent|failed|skipped
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable()->index();
            $table->text('last_error')->nullable();
            $table->json('payload')->nullable();   // event body with already-hashed user_data
            $table->json('response')->nullable();
            $table->boolean('test_mode')->default(false);
            $table->timestamp('event_time')->useCurrent();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['event_name', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_events');
    }
};
