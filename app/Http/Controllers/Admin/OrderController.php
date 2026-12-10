<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Read-only order list, detail and CSV export. */
class OrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = $this->filtered($request)->with('items')->latest('id')->paginate(25)->withQueryString();

        return view('admin.orders.index', ['orders' => $orders, 'statuses' => Order::STATUSES, 'syncStatuses' => Order::SYNC_STATUSES]);
    }

    public function show(Order $order)
    {
        return view('admin.orders.show', ['order' => $order->load('items')]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->with('items')->latest('id');
        $name = 'orders-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel (Bengali text)
            fputcsv($out, ['Order #', 'Date', 'Status', 'Customer', 'Phone', 'Address', 'Items', 'Subtotal', 'Delivery', 'Total', 'Payment', 'Bizmation status', 'Bizmation ID', 'UTM source', 'UTM campaign']);
            $query->chunk(500, function ($orders) use ($out) {
                foreach ($orders as $o) {
                    fputcsv($out, array_map([$this, 'csvSafe'], [
                        $o->order_number, $o->created_at->format('Y-m-d H:i'), $o->status, $o->customer_name, $o->customer_phone,
                        $o->customer_address, $o->items->map(fn ($i) => $i->product_name.' ('.$i->package_name.') x'.$i->quantity)->implode('; '),
                        $o->subtotal, $o->delivery_charge, $o->total, $o->payment_method, $o->bizmation_status, $o->bizmation_order_id,
                        $o->utm['utm_source'] ?? '', $o->utm['utm_campaign'] ?? '',
                    ]));
                }
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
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
        if ($s = trim((string) $request->query('q'))) {
            $digits = preg_replace('/\D/', '', $s);
            $q->where(function ($w) use ($s, $digits) {
                $w->where('order_number', 'like', "%{$s}%")->orWhere('customer_name', 'like', "%{$s}%");
                if (strlen($digits) >= 4) {
                    $w->orWhere('customer_phone', 'like', "%{$digits}%");
                }
            });
        }
        if ($st = $request->query('status')) {
            $q->where('status', $st);
        }
        if ($sync = $request->query('sync')) {
            $q->where('bizmation_status', $sync);
        }
        if ($from = $request->date('from')) {
            $q->where('created_at', '>=', $from->startOfDay());
        }
        if ($to = $request->date('to')) {
            $q->where('created_at', '<=', $to->endOfDay());
        }

        return $q;
    }
}
