<?php

use App\Support\Settings;

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get($key, $default);
    }
}

if (! function_exists('bn_digits')) {
    /** Convert ASCII digits to Bengali digits for display. */
    function bn_digits(string|int|float $value): string
    {
        return strtr((string) $value, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }
}

if (! function_exists('taka')) {
    /** Format an amount as ৳১,১৫০ (Bengali digits, no decimals when whole). */
    function taka(float|int|string|null $amount, bool $bengali = true): string
    {
        $amount = (float) $amount;
        $formatted = number_format($amount, fmod($amount, 1.0) == 0.0 ? 0 : 2);
        $symbol = setting('store.currency_symbol', '৳');

        return $symbol.($bengali ? bn_digits($formatted) : $formatted);
    }
}
