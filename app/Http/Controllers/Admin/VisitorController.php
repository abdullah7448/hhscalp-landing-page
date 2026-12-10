<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Visitor;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Visitor analytics: one row per visitor, event timeline, filters, CSV for Custom Audiences. */
class VisitorController extends Controller
{
    private const SORTS = ['recent' => 'last_seen_at', 'time' => 'time_spent', 'video' => 'video_seconds', 'scroll' => 'max_scroll', 'visits' => 'visits', 'clicks' => 'clicks'];

    public function index(Request $request)
    {
        $sort = self::SORTS[$request->query('sort')] ?? 'last_seen_at';
        $visitors = $this->filtered($request)->orderByDesc($sort)->orderByDesc('id')->paginate(50)->withQueryString();

        // Cards and the campaign table follow the date / campaign filters, not the per-visitor ones.
        $base = fn () => $this->scoped($request);
        $totals = [
            'all' => $base()->count(),
            'facebook' => $base()->where(fn ($w) => $w->where('utm_source', 'like', '%facebook%')->orWhere('utm_source', 'like', 'fb%')->orWhere('utm_source', 'like', '%instagram%')->orWhere('has_fbclid', true))->count(),
            'identified' => $base()->whereNotNull('phone')->count(),
            'returning' => $base()->where('visits', '>', 1)->count(),
            'video' => $base()->where('video_seconds', '>', 0)->count(),
            'failed' => $base()->where('status', 'failed')->count(),
            'completed' => $base()->where('status', 'completed')->count(),
            'avg_time' => (int) $base()->where('time_spent', '>', 0)->avg('time_spent'),
        ];

        // Facebook campaign / content (ad) performance.
        $campaigns = $base()->whereNotNull('utm_campaign')
            ->selectRaw("utm_campaign, utm_content, COUNT(*) AS visitors, SUM(phone IS NOT NULL) AS identified, SUM(status = 'completed') AS orders,
                SUM(status = 'failed') AS failed, AVG(time_spent) AS avg_time, AVG(video_seconds) AS avg_video, AVG(max_scroll) AS avg_scroll")
            ->groupBy('utm_campaign', 'utm_content')->orderByDesc('visitors')->limit(20)->get();

        $options = [
            'campaigns' => Visitor::whereNotNull('utm_campaign')->distinct()->orderBy('utm_campaign')->limit(200)->pluck('utm_campaign'),
            'contents' => Visitor::whereNotNull('utm_content')
                ->when($request->query('campaign'), fn ($q, $c) => $q->where('utm_campaign', $c))
                ->distinct()->orderBy('utm_content')->limit(200)->pluck('utm_content'),
        ];

        return view('admin.visitors.index', compact('visitors', 'totals', 'campaigns', 'options'));
    }

    /** Timeline of one visitor (HTML fragment for the drawer, or a full page). */
    public function show(Request $request, Visitor $visitor)
    {
        $events = $visitor->events()->orderBy('occurred_at')->orderBy('id')->limit(1000)->get();
        $view = $request->ajax() ? 'admin.visitors._timeline' : 'admin.visitors.show';

        return view($view, compact('visitor', 'events'));
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->orderByDesc(self::SORTS[$request->query('sort')] ?? 'last_seen_at')->orderByDesc('id');
        $name = 'visitors-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Bengali text
            // phone / fn / ln / country / external_id columns match Meta Custom Audience upload.
            fputcsv($out, ['phone', 'fn', 'ln', 'country', 'external_id', 'name', 'address', 'status', 'visits', 'returning',
                'utm_source', 'campaign', 'content', 'ad', 'time_on_site_seconds', 'video_seconds', 'videos', 'max_scroll', 'last_section', 'clicks', 'last_click', 'last_click_section', 'first_seen', 'last_seen']);
            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $v) {
                    [$fn, $ln] = \App\Services\Meta\UserData::splitName($v->name);
                    fputcsv($out, array_map([$this, 'csvSafe'], [
                        Phone::toMeta($v->phone) ?? '', $fn ?? '', $ln ?? '', 'bd', $v->uuid, $v->name, $v->address, $v->status,
                        $v->visits, $v->visits > 1 ? 'yes' : 'no', $v->utm_source, $v->campaignLabel(), $v->utm_content, $v->adLabel(), $v->time_spent, $v->video_seconds,
                        collect($v->videos())->map(fn ($x) => ($x['title'] ?: $x['id']).' '.$x['seconds'].'s '.$x['percent'].'%')->implode('; '), $v->max_scroll,
                        $v->last_section, $v->clicks, $v->last_click, $v->last_click_section, $v->first_seen_at?->format('Y-m-d H:i'), $v->last_seen_at?->format('Y-m-d H:i'),
                    ]));
                }
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function csvSafe(mixed $v): string
    {
        $v = (string) $v;

        return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
    }

    /** Date, campaign and content filters (shared by the cards, the campaign table and the list). */
    private function scoped(Request $request): Builder
    {
        $q = Visitor::query();
        if ($c = $request->query('campaign')) {
            $q->where('utm_campaign', (string) $c);
        }
        if ($c = $request->query('content')) {
            $q->where('utm_content', (string) $c);
        }
        if ($from = $request->date('from')) {
            $q->where('last_seen_at', '>=', $from->startOfDay());
        }
        if ($to = $request->date('to')) {
            $q->where('last_seen_at', '<=', $to->endOfDay());
        }

        return $q;
    }

    private function filtered(Request $request): Builder
    {
        $q = $this->scoped($request);
        if ($s = trim((string) $request->query('q'))) {
            $digits = preg_replace('/\D/', '', strtr($s, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
            $q->where(function ($w) use ($s, $digits) {
                $w->where('name', 'like', "%{$s}%")->orWhere('uuid', 'like', "{$s}%");
                if (strlen($digits) >= 4) {
                    $w->orWhere('phone', 'like', '%'.substr($digits, -10).'%');
                }
            });
        }
        match ($request->query('who')) {
            'identified' => $q->whereNotNull('phone'),
            'anonymous' => $q->whereNull('phone'),
            'returning' => $q->where('visits', '>', 1),
            'new' => $q->where('visits', 1),
            default => null,
        };
        if (isset(Visitor::STATUSES[$request->query('status')])) {
            $q->where('status', $request->query('status'));
        }
        if ($request->query('video') === '1') {
            $q->where('video_seconds', '>', 0);
        }
        if (isset(Visitor::SECTIONS[$request->query('section')])) {
            $q->where('last_section', $request->query('section'));
        }
        if ($src = trim((string) $request->query('source'))) {
            $q->where(fn ($w) => $w->where('utm_source', 'like', "%{$src}%")->orWhere('utm_content', 'like', "%{$src}%")->orWhere('last_utm', 'like', "%{$src}%")->orWhere('first_utm', 'like', "%{$src}%"));
        }

        return $q;
    }
}
