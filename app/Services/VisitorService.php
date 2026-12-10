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
        foreach ($batch['events'] as $e) {
            $type = $e['type'];
            $data = is_array($e['data'] ?? null) ? $this->cleanData($e['data']) : null;
            $at = isset($e['t']) && is_numeric($e['t']) ? $this->time((int) $e['t']) : $now;
            if ($type === 'visit' && $v->last_session_id !== $session) {
                $data = array_filter(($data ?? []) + ['utm' => Attribution::utm($request) ?: null, 'referrer' => $request->session()->get('attr.referrer')]);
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
            }
            if ($type === 'video') {
                $video += max(0, min(600, (int) ($data['watched'] ?? 0)));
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
        $summary = $batch['summary'] ?? [];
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

    /** One line for the call centre (Bizmation order note): where the customer came from and what they did. */
    public function summaryLine(?string $uuid): ?string
    {
        $v = $this->find($uuid);
        if (! $v) {
            return null;
        }
        $parts = [];
        $src = trim(($v->utm_source ?? '').($v->utm_content ? ' / '.$v->utm_content : ''));
        if ($src !== '') {
            $parts[] = 'Source: '.$src;
        }
        if ($v->video_seconds) {
            $parts[] = 'Video '.$v->videoTime();
        }
        if ($v->max_scroll) {
            $parts[] = 'Scroll '.$v->max_scroll.'%';
        }
        if ($v->visits > 1) {
            $parts[] = 'Visits '.$v->visits;
        }

        return $parts ? implode(' | ', $parts) : null;
    }

    private function attribution(Request $request, Visitor $v): array
    {
        $utm = Attribution::utm($request);
        $out = [];
        if ($utm) {
            $out['last_utm'] = $utm;
            $out['utm_source'] = $utm['utm_source'] ?? $v->utm_source;
            $out['utm_content'] = $utm['utm_content'] ?? $v->utm_content;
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
