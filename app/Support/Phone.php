<?php

namespace App\Support;

class Phone
{
    /**
     * Normalize a Bangladeshi mobile number to 01XXXXXXXXX (the format Bizmation requires).
     * Accepts Bengali digits, spaces, dashes, +880 / 880 / 0088 prefixes. Returns null if invalid.
     */
    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', strtr($raw, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
        if (str_starts_with($digits, '0088')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '8800') && strlen($digits) === 14) {
            $digits = substr($digits, 3); // "+880 01712..."
        } elseif (str_starts_with($digits, '88') && strlen($digits) === 13) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 10 && $digits[0] === '1') {
            $digits = '0'.$digits;
        }

        return preg_match('/^01[3-9]\d{8}$/', $digits) ? $digits : null;
    }

    /** E.164 digits without "+" for Meta `ph` (e.g. 8801712345678). */
    public static function toMeta(?string $raw): ?string
    {
        $local = self::normalize($raw);

        return $local ? '88'.$local : null;
    }

    public static function mask(?string $phone): string
    {
        $p = (string) $phone;

        return strlen($p) > 5 ? substr($p, 0, 3).str_repeat('*', strlen($p) - 5).substr($p, -2) : '***';
    }
}
