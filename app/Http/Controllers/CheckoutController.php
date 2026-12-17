<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Models\Order;
use App\Support\OrderGuard;
use App\Services\OrderException;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CheckoutController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function store(CheckoutRequest $request): JsonResponse
    {
        $data = $request->validated();

        // Customer closes the page while waiting: still finish, or the server Purchase (sent after the response) is lost.
        ignore_user_abort(true);

        // A retried submit of the same order still gets its order; a new order within 24 h does not.
        $recent = OrderGuard::recentOrder($request);
        if ($recent && ! Order::where('idempotency_key', $data['idempotency_key'])->exists()) {
            return response()->json(['already_ordered' => true, 'order_number' => $recent->order_number], 409);
        }

        try {
            [$order, $created] = $this->orders->place($data, $request);
        } catch (OrderException $e) {
            $this->orders->recordFailure($data, $request, $e->reason, $e->getMessage());

            return response()->json(['message' => $e->reason === 'out_of_stock'
                ? 'দুঃখিত, পণ্যটির স্টক শেষ। আমাদের প্রতিনিধি আপনার সাথে যোগাযোগ করবেন।'
                : 'দুঃখিত, নির্বাচিত প্যাকেজটি এখন পাওয়া যাচ্ছে না। পেজটি রিফ্রেশ করে আবার চেষ্টা করুন।'], 422);
        } catch (\Throwable $e) {
            Log::error('Checkout failed', ['error' => $e->getMessage(), 'exception' => get_class($e)]);
            $this->orders->recordFailure($data, $request, 'server_error', get_class($e).': '.$e->getMessage());

            return response()->json(['message' => 'দুঃখিত, একটি সমস্যা হয়েছে। আমাদের প্রতিনিধি আপনার সাথে যোগাযোগ করবেন, অথবা কল করুন '.setting('store.phone').'।'], 500);
        }

        // One-time flag: the success page renders the browser Purchase pixel only on this first visit.
        if ($created) {
            $request->session()->put('purchase_pixel', $order->id);
        }

        $response = response()->json(['redirect' => route('order.success', $order), 'order_number' => $order->order_number]);

        return OrderGuard::isTester($request) ? $response : $response->withCookie(OrderGuard::orderedCookie($order));
    }

    /** Incomplete checkout saved in this browser (our own draft) → failed order for Bizmation. */
    public function incomplete(Request $request): JsonResponse
    {
        if (! app(\App\Support\Settings::class)->bool('checkout.capture_abandoned')) {
            return response()->noContent();
        }
        $data = $request->validate([
            'draft_key' => ['required', 'string', 'regex:/^[A-Za-z0-9\-_.]{8,64}$/'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'min:3', 'max:500'],
            'product_id' => ['nullable', 'integer'],
            'package_id' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $failed = $this->orders->recordFailure($data, $request, 'abandoned');

        return response()->json(['ok' => (bool) $failed]);
    }
}
