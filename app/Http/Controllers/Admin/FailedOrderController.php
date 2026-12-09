<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FailedOrder;
use Illuminate\Http\Request;

/** Read-only list of incomplete / failed checkouts (also sent to Bizmation). */
class FailedOrderController extends Controller
{
    public function index(Request $request)
    {
        $q = FailedOrder::query()->latest('id');
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('customer_name', 'like', "%{$s}%")
                ->orWhere('customer_phone', 'like', '%'.preg_replace('/\D/', '', $s).'%'));
        }

        return view('admin.failed.index', ['items' => $q->paginate(25)->withQueryString(), 'reasons' => FailedOrder::REASONS]);
    }

    public function show(FailedOrder $failedOrder)
    {
        return view('admin.failed.show', ['f' => $failedOrder->load('convertedOrder')]);
    }
}
