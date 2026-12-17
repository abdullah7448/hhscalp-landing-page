<?php

use App\Support\Attribution;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = ['ad_source', 'ad_campaign', 'ad_adset', 'ad_name', 'ad_content', 'ad_placement'];

    public function up(): void
    {
        // The ad each order came from, readable and filterable (Admin → Marketing data).
        Schema::table('orders', function (Blueprint $table) {
            foreach (self::COLUMNS as $c) {
                $table->string($c, 150)->nullable();
            }
            $table->index('ad_campaign');
            $table->index('ad_adset');
        });

        // Orders placed before these columns existed.
        DB::table('orders')->orderBy('id')->chunkById(200, function ($orders) {
            foreach ($orders as $o) {
                $utm = json_decode((string) $o->utm, true) ?: $this->earlierUtm($o);
                DB::table('orders')->where('id', $o->id)->update(Attribution::labels([
                    'utm' => $utm, 'landing_url' => $o->landing_url, 'referrer' => $o->referrer,
                ]));
            }
        });
    }

    /** Order without UTM: the last ad visit of the same browser in the 30 days before it, as new orders do. */
    private function earlierUtm(object $o): ?array
    {
        if (! $o->visitor_id || Attribution::hasFbclid($o->landing_url)) {
            return null;
        }
        $visits = DB::table('visitor_events')->join('visitors', 'visitors.id', '=', 'visitor_events.visitor_id')
            ->where('visitors.uuid', $o->visitor_id)->where('visitor_events.type', 'visit')
            ->where('visitor_events.occurred_at', '<=', $o->created_at)
            ->where('visitor_events.occurred_at', '>=', Illuminate\Support\Carbon::parse($o->created_at)->subDays(Attribution::UTM_DAYS))
            ->orderByDesc('visitor_events.occurred_at')->limit(50)->pluck('visitor_events.data');
        foreach ($visits as $data) {
            $utm = json_decode((string) $data, true)['utm'] ?? null;
            if (is_array($utm) && $utm) {
                return $utm;
            }
        }

        return null;
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['ad_campaign']);
            $table->dropIndex(['ad_adset']);
            $table->dropColumn(self::COLUMNS);
        });
    }
};
