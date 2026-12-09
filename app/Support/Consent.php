<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Marketing/analytics consent. The visitor's choice is stored in the first-party
 * cookie `hh_consent` ("granted" | "denied") by the consent banner.
 */
class Consent
{
    public const COOKIE = 'hh_consent';

    public static function mode(): string
    {
        $m = (string) setting('consent.mode', 'opt_out');

        return in_array($m, ['off', 'opt_out', 'opt_in'], true) ? $m : 'opt_out';
    }

    public static function allowsMarketing(Request $request): bool
    {
        $choice = $request->cookie(self::COOKIE);

        return match (self::mode()) {
            'off' => true,
            'opt_in' => $choice === 'granted',
            default => $choice !== 'denied',
        };
    }
}
