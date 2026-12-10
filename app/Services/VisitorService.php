<?php

namespace App\Services;

use App\Models\FailedOrder;
use App\Models\Order;
use App\Models\Visitor;
use App\Models\VisitorEvent;
use App\Support\Attribution;
use App\Support\Phone;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Visitor identity + behaviour (dashboard data). Everything is tied to the
 * first-party visitor ID (cookie hh_vid); name/phone/address once known.
 */
class VisitorService
{
    /** Event types the browser may send. */
    public const TYPES = ['visit', 'click', 'scroll', 'section', 'section_time', 'video', 'form', 'identify', 'leave'];

    public function find(?string $uuid): ?Visitor
    {
        return Attribution::validVisitorId($uuid) ? Visitor::where('uuid', $uuid)->first() : null;
    }

    public function resolve(string $uuid): Visitor
    {
        try {
            return Visitor::firstOrCreate(['uuid' => $uuid], ['first_seen_at' => now(), 'last_seen_at' => now(), 'visits' => 1]);
        } catch (QueryException) {
            return Visitor::where('uuid', $uuid)->firstOrFail(); // created by a parallel request
        }
    }

    /**
     * Store a batch of browser events and update the visitor's totals.
     *
     * @param  array{session_id:string, events:array, identity?:array, summary?:array}  $batch
     */
    public function ingest(Request $request, string $uuid, array $batch): Visitor
    {
        $v = $this->resolve($uuid);
        $session = $batch['session_id'];
        $now = now();
        $updates = ['last_seen_at' => $now];

        // A new browser session = a new visit.
        if ($v->last_session_id !== $session) {
            if ($v->last_session_id !== null) {
                $updates['visits'] = $v->visits + 1;
            }
            $updates['last_session_id'] = $session;
            $updates += $this->attribution($request, $v);
        }

        $rows = [];
        $clicks = 0;
        $video = 0;
        $videos = (array) ($v->video_watch ?? []);
        $sections = (array) ($v->section_times ?? []);
        foreach ($batch['events'] as $e) {
            $type = $e['type'];
            $data = is_array($e['data'] ?? null) ? $this->cleanData($e['data']) : null;
            $at = isset($e['t']) && is_numeric($e['t']) ? $this->time((int) $e['t']) : $now;
            if ($type === 'visit' && $v->last_session_id !== $session) {
                $data = array_filter(($data ?? []) + ['utm' => Attribution::utm($request) ?: null, 'url' => $request->session()->get('attr.landing_url'), 'referrer' => $request->session()->get('attr.referrer')]);
            }
            $rows[] = [
                'visitor_id' => $v->id,
                'session_id' => $session,
                'type' => $type,
                'name' => isset($e['name']) ? Str::limit((string) $e['name'], 150, '') : null,
                'data' => $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null,
                'occurred_at' => $at,
                'created_at' => $now,
            ];
            if ($type === 'click') {
                $clicks++;
                if (! isset($updates['last_click_at']) || $at >= $updates['last_click_at']) {
                    $sec = (string) ($data['section'] ?? '');
                    $updates['last_click'] = Str::limit((string) ($e['name'] ?? ''), 150, '') ?: null;
                    $updates['last_click_section'] = isset(Visitor::SECTIONS[$sec]) ? $sec : null;
                    $updates['last_click_at'] = $at;
                }
            }
            if ($type === 'video') {
                $w = max(0, min(600, (int) ($data['watched'] ?? 0)));
                $video += $w;
                $vid = Str::limit(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($data['video'] ?? '')), 40, '');
                if ($vid !== '' && (count($videos) < 30 || isset($videos[$vid]))) {
                    $row = $videos[$vid] ?? ['t' => null, 's' => 0, 'p' => 0];
                    $row['s'] = (int) $row['s'] + $w;
                    $row['p'] = max((int) $row['p'], min(100, (int) ($data['percent'] ?? 0)));
                    if (! empty($data['title'])) {
                        $row['t'] = Str::limit((string) $data['title'], 80, '');
                    }
                    $videos[$vid] = $row;
                }
            }
            if ($type === 'section_time' && $data) {
                foreach ($data as $k => $s) {
                    if (isset(Visitor::SECTIONS[$k]) && is_numeric($s)) {
                        $sections[$k] = (int) ($sections[$k] ?? 0) + max(0, min(1800, (int) $s));
                    }
                }
            }
            if ($type === 'form') {
                $updates['form_started'] = true;
            }
        }
        if ($rows) {
            VisitorEvent::insert($rows);
        }

        if ($clicks) {
            $updates['clicks'] = $v->clicks + $clicks;
        }
        if ($video) {
            $updates['video_seconds'] = $v->video_seconds + $video;
        }
        if ($videos !== (array) ($v->video_watch ?? [])) {
            $updates['video_watch'] = $videos;
        }
        if ($sections !== (array) ($v->section_times ?? [])) {
            $updates['section_times'] = $sections;
        }
        $summary = $batch['summary'] ?? [];
        // Time on site: the browser sends the running total of visible seconds for this page view.
        if (isset($summary['active'], $summary['pv']) && is_numeric($summary['active'])) {
            $active = max(0, min(86400, (int) $summary['active']));
            $delta = $v->last_pv === $summary['pv'] ? $active - (int) $v->last_pv_active : $active;
            if ($delta > 0) {
                $updates['time_spent'] = (int) $v->time_spent + min(1800, $delta);
            }
            $updates['last_pv'] = $summary['pv'];
            $updates['last_pv_active'] = max($active, $v->last_pv === $summary['pv'] ? (int) $v->last_pv_active : 0);
        }
        if (isset($summary['max_scroll'])) {
            $updates['max_scroll'] = max((int) $v->max_scroll, min(100, (int) $summary['max_scroll']));
        }
        if (! empty($summary['last_section']) && isset(Visitor::SECTIONS[$summary['last_section']])) {
            $updates['last_section'] = $summary['last_section'];
        }

        $v->fill($updates);
        if (! empty($batch['identity'])) {
            $this->applyIdentity($v, $batch['identity']);
        }
        $v->save();

        return $v;
    }

    /** Name / phone / address typed by the visitor. Only valid, non-empty values overwrite. */
    public function applyIdentity(Visitor $v, array $identity): void
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) ($identity['name'] ?? '')));
        $phone = Phone::normalize($identity['phone'] ?? null);
        $address = trim((string) ($identity['address'] ?? ''));
        if (mb_strlen($name) >= 2) {
            $v->name = Str::limit($name, 120, '');
        }
        if ($phone) {
            $v->phone = $phone;
        }
        if (mb_strlen($address) >= 3) {
            $v->address = Str::limit($address, 500, '');
        }
        if (($v->phone || $v->name) && ! $v->identified_at) {
            $v->identified_at = now();
        }
    }

    public function orderPlaced(Order $order): void
    {
        if (! $order->visitor_id || ! Attribution::validVisitorId($order->visitor_id)) {
            return;
        }
        $v = $this->resolve($order->visitor_id);
        $this->applyIdentity($v, ['name' => $order->customer_name, 'phone' => $order->customer_phone, 'address' => $order->customer_address]);
        $v->fill(['status' => 'completed', 'last_order_id' => $order->id, 'last_seen_at' => now()])->save();
        $v->events()->create(['type' => 'order', 'name' => $order->order_number, 'data' => ['total' => (float) $order->total], 'occurred_at' => now()]);
    }

    public function orderFailed(FailedOrder $f): void
    {
        if (! $f->visitor_id || ! Attribution::validVisitorId($f->visitor_id)) {
            return;
        }
        $v = $this->resolve($f->visitor_id);
        $this->applyIdentity($v, ['name' => $f->customer_name, 'phone' => $f->customer_phone, 'address' => $f->customer_address]);
        if ($v->status !== 'completed') {
            $v->status = 'failed';
        }
        $v->save();
        $v->events()->create(['type' => 'failed_order', 'name' => FailedOrder::REASONS[$f->reason] ?? $f->reason, 'data' => ['failed_order_id' => $f->id], 'occurred_at' => now()]);
    }

    private function attribution(Request $request, Visitor $v): array
    {
        $utm = Attribution::utm($request);
        $out = [];
        if ($utm) {
            $out['last_utm'] = $utm;
            $out['utm_source'] = $utm['utm_source'] ?? $v->utm_source;
            $out['utm_content'] = $utm['utm_content'] ?? ($utm['ad_name'] ?? $v->utm_content);
            $out['utm_campaign'] = Str::limit((string) ($utm['utm_campaign'] ?? $utm['campaign_name'] ?? $utm['campaign_id'] ?? $v->utm_campaign), 150, '') ?: null;
            if (! $v->first_utm) {
                $out['first_utm'] = $utm;
            }
        }
        if (! $v->referrer && ($ref = $request->session()->get('attr.referrer'))) {
            $out['referrer'] = $ref;
        }
        if (! $v->landing_url && ($url = $request->session()->get('attr.landing_url'))) {
            $out['landing_url'] = $url;
        }
        if (Attribution::fbc($request)) {
            $out['has_fbclid'] = true;
        }

        return $out;
    }

    /** Keep only small scalar values (no nested blobs) from browser data. */
    private function cleanData(array $data): array
    {
        $out = [];
        foreach (array_slice($data, 0, 20, true) as $k => $val) {
            $k = Str::limit(preg_replace('/[^A-Za-z0-9_]/', '', (string) $k), 40, '');
            if ($k === '') {
                continue;
            }
            if (is_array($val)) {
                $val = array_map(fn ($x) => is_scalar($x) ? (is_string($x) ? Str::limit($x, 100, '') : $x) : null, array_slice($val, 0, 20, true));
            } elseif (is_string($val)) {
                $val = Str::limit($val, 300, '');
            } elseif (! is_scalar($val) && $val !== null) {
                continue;
            }
            $out[$k] = $val;
        }

        return $out;
    }

    /** Browser timestamps (ms) are trusted only within the last day; otherwise now. */
    private function time(int $ms): \Illuminate\Support\Carbon
    {
        $t = \Illuminate\Support\Carbon::createFromTimestampMs($ms);

        return $t->between(now()->subDay(), now()->addMinutes(5)) ? $t : now();
    }
}
