<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * One order per browser per 24 hours (our representatives call every customer to confirm),
 * plus a tester mode for the team that lifts the limit.
 *
 * - After an order, the browser gets the encrypted cookie "hh_ordered" (24 h).
 * - Opening https://site/?tester=KEY sets the encrypted cookie "hh_tester" (30 days):
 *   no limit, orders can be placed again and again. https://site/?tester=off leaves tester mode.
 *   KEY is TESTER_KEY in .env, or the one generated in Admin → Settings.
 */
class OrderGuard
{
    public const ORDERED = 'hh_ordered';
    public const TESTER = 'hh_tester';
    public const HOURS = 24;

    public static function key(): string
    {
        return (string) setting('tester.key', '');
    }

    /** Value stored in the tester cookie: changes when the key changes, so old links stop working. */
    private static function token(): string
    {
        return hash_hmac('sha256', 'hh-tester', self::key().'|'.config('app.key'));
    }

    public static function isTester(Request $request): bool
    {
        $c = $request->cookie(self::TESTER);

        return self::key() !== '' && is_string($c) && hash_equals(self::token(), $c);
    }

    public static function validKey(?string $given): bool
    {
        return self::key() !== '' && is_string($given) && hash_equals(self::key(), $given);
    }

    public static function testerCookie(): \Symfony\Component\HttpFoundation\Cookie
    {
        return Cookie::make(self::TESTER, self::token(), 60 * 24 * 30);
    }

    /** The order this browser placed in the last 24 h, if any (never for testers). */
    public static function recentOrder(Request $request): ?Order
    {
        if (self::isTester($request)) {
            return null;
        }
        $token = $request->cookie(self::ORDERED);
        if (! is_string($token) || $token === '') {
            return null;
        }

        return Order::where('public_token', $token)->where('created_at', '>=', now()->subHours(self::HOURS))->first();
    }

    public static function orderedCookie(Order $order): \Symfony\Component\HttpFoundation\Cookie
    {
        return Cookie::make(self::ORDERED, $order->public_token, 60 * self::HOURS);
    }
}
