<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Which ad each order came from: totals per campaign + ad set, the order list, CSV. Read-only. */
class MarketingController extends Controller
{
    /** Dates are stored in UTC; the page shows and filters Bangladesh time. */
    public const TZ = 'Asia/Dhaka';

    /** Filter value for "orders without this information". */
    public const NONE = '__none';

    private const FILTERS = ['source' => 'ad_source', 'campaign' => 'ad_campaign', 'adset' => 'ad_adset', 'content' => 'ad_content'];

    public function index(Request $request)
    {
        $orders = $this->filtered($request)->with(['items', 'trackingEvents' => fn ($q) => $q->where('event_name', 'Purchase')])
            ->latest('id')->paginate(50)->withQueryString();

        $groups = $this->filtered($request)
            ->selectRaw('ad_campaign, ad_adset, COUNT(*) AS orders, SUM(total) AS sales, MAX(created_at) AS last_order')
            ->groupBy('ad_campaign', 'ad_adset')->orderByDesc('orders')->orderByDesc('sales')->limit(100)->get();

        $totals = [
            'orders' => $this->filtered($request)->count(),
            'sales' => (float) $this->filtered($request)->sum('total'),
            'known' => $this->filtered($request)->whereNotNull('ad_campaign')->count(),
        ];

        $options = [];
        foreach (self::FILTERS as $key => $column) {
            $options[$key] = Order::whereNotNull($column)->distinct()->orderBy($column)->limit(300)->pluck($column);
        }

        return view('admin.marketing.index', compact('orders', 'groups', 'totals', 'options') + ['tz' => self::TZ, 'none' => self::NONE]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->with('items')->latest('id');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Bengali text
            fputcsv($out, ['Order ID', 'Date', 'Name', 'Phone', 'Address', 'Product', 'Quantity', 'Total', 'Source', 'Campaign', 'Ad set', 'Ad', 'Content', 'Placement', 'Campaign ID', 'Ad set ID', 'Ad ID', 'Bizmation ID', 'Landing URL']);
            $query->chunk(500, function ($orders) use ($out) {
                foreach ($orders as $o) {
                    fputcsv($out, array_map([$this, 'csvSafe'], [
                        $o->order_number, $o->created_at->timezone(self::TZ)->format('Y-m-d H:i'), $o->customer_name, $o->customer_phone, $o->customer_address,
                        $o->items->pluck('product_name')->implode('; '), $o->items->sum('quantity'), $o->total,
                        $o->ad_source, $o->ad_campaign, $o->ad_adset, $o->ad_name, $o->ad_content, $o->ad_placement,
                        $o->utm['campaign_id'] ?? '', $o->utm['adset_id'] ?? '', $o->utm['ad_id'] ?? '', $o->bizmation_order_id, $o->landing_url,
                    ]));
                }
            });
            fclose($out);
        }, 'marketing-data-'.now(self::TZ)->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Prevent CSV formula injection when opened in Excel. */
    public function csvSafe(mixed $v): string
    {
        $v = (string) $v;

        return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
    }

    private function filtered(Request $request): Builder
    {
        $q = Order::query();
        if (is_string($s = $request->query('q')) && ($s = trim($s)) !== '') {
            $digits = preg_replace('/\D/', '', strtr($s, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
            $q->where(function ($w) use ($s, $digits) {
                $w->where('order_number', 'like', "%{$s}%")->orWhere('customer_name', 'like', "%{$s}%")->orWhere('customer_address', 'like', "%{$s}%");
                if (strlen($digits) >= 4) {
                    $w->orWhere('customer_phone', 'like', '%'.substr($digits, -10).'%');
                }
            });
        }
        foreach (self::FILTERS as $key => $column) {
            $v = $request->query($key);
            if ($v === self::NONE) {
                $q->whereNull($column);
            } elseif (is_string($v) && $v !== '') {
                $q->where($column, $v);
            }
        }
        if ($from = $this->day($request->query('from'))) {
            $q->where('created_at', '>=', $from->startOfDay()->utc());
        }
        if ($to = $this->day($request->query('to'))) {
            $q->where('created_at', '<=', $to->endOfDay()->utc());
        }

        return $q;
    }

    private function day(mixed $v): ?Carbon
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? Carbon::parse($v, self::TZ) : null;
    }
}
