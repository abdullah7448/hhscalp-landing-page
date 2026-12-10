<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Last button / link the visitor clicked, and the page section it was in.
        Schema::table('visitors', function (Blueprint $table) {
            $table->string('last_click', 150)->nullable()->after('clicks');
            $table->string('last_click_section', 40)->nullable()->after('last_click');
            $table->timestamp('last_click_at')->nullable()->after('last_click_section');
        });
    }

    public function down(): void
    {
        Schema::table('visitors', function (Blueprint $table) {
            $table->dropColumn(['last_click', 'last_click_section', 'last_click_at']);
        });
    }
};
