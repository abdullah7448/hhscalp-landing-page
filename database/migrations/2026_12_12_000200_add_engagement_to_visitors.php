<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitors', function (Blueprint $table) {
            $table->unsignedInteger('time_spent')->default(0)->after('video_seconds');   // seconds the page was open and visible
            $table->json('video_watch')->nullable()->after('time_spent');                // {video id: {t: title, s: seconds, p: max %}}
            $table->json('section_times')->nullable()->after('last_section');            // {section: seconds}
            $table->string('utm_campaign', 150)->nullable()->after('utm_source')->index();
            $table->string('last_pv', 40)->nullable()->after('last_session_id');         // page view the time counter belongs to
            $table->unsignedInteger('last_pv_active')->default(0)->after('last_pv');
            $table->index('utm_content');
        });

        // Campaign for visitors recorded before this column existed.
        DB::table('visitors')->whereNotNull('last_utm')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $r) {
                $u = json_decode((string) $r->last_utm, true) ?: [];
                $c = $u['campaign_name'] ?? $u['utm_campaign'] ?? $u['campaign_id'] ?? null;
                if ($c) {
                    DB::table('visitors')->where('id', $r->id)->update(['utm_campaign' => mb_substr($c, 0, 150)]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('visitors', function (Blueprint $table) {
            $table->dropIndex(['utm_content']);
            $table->dropIndex(['utm_campaign']);
            $table->dropColumn(['time_spent', 'video_watch', 'section_times', 'utm_campaign', 'last_pv', 'last_pv_active']);
        });
    }
};
