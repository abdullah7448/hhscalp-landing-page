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
    public function index(Request $request)
    {
        $visitors = $this->filtered($request)->latest('last_seen_at')->paginate(50)->withQueryString();
        $totals = [
            'all' => Visitor::count(),
            'identified' => Visitor::whereNotNull('phone')->count(),
            'returning' => Visitor::where('visits', '>', 1)->count(),
            'failed' => Visitor::where('status', 'failed')->count(),
            'completed' => Visitor::where('status', 'completed')->count(),
            'video' => Visitor::where('video_seconds', '>', 0)->count(),
        ];

        return view('admin.visitors.index', compact('visitors', 'totals'));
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
        $query = $this->filtered($request)->latest('last_seen_at');
        $name = 'visitors-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Bengali text
            // phone / fn / ln / country / external_id columns match Meta Custom Audience upload.
            fputcsv($out, ['phone', 'fn', 'ln', 'country', 'external_id', 'name', 'address', 'status', 'visits', 'returning',
                'utm_source', 'utm_content', 'campaign', 'ad', 'video_seconds', 'max_scroll', 'last_section', 'clicks', 'last_click', 'last_click_section', 'first_seen', 'last_seen']);
            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $v) {
                    [$fn, $ln] = \App\Services\Meta\UserData::splitName($v->name);
                    fputcsv($out, array_map([$this, 'csvSafe'], [
                        Phone::toMeta($v->phone) ?? '', $fn ?? '', $ln ?? '', 'bd', $v->uuid, $v->name, $v->address, $v->status,
                        $v->visits, $v->visits > 1 ? 'yes' : 'no', $v->utm_source, $v->utm_content, $v->campaignLabel(), $v->adLabel(), $v->video_seconds, $v->max_scroll,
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

    private function filtered(Request $request): Builder
    {
        $q = Visitor::query();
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
        if ($from = $request->date('from')) {
            $q->where('last_seen_at', '>=', $from->startOfDay());
        }
        if ($to = $request->date('to')) {
            $q->where('last_seen_at', '<=', $to->endOfDay());
        }

        return $q;
    }
}
