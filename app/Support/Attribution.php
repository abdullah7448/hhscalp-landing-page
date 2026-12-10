<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * First-party attribution data needed for Meta matching and order records.
 * Only our own cookies and Meta's own first-party cookies (_fbp/_fbc) are read.
 */
class Attribution
{
    public const VISITOR_COOKIE = 'hh_vid';
    public const FBC_COOKIE = 'hh_fbc';
    // UTM plus Meta ad URL parameters (set in Ads Manager → URL parameters, e.g. ad_name={{ad.name}}).
    public const UTM_KEYS = [
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'utm_id',
        'campaign_id', 'campaign_name', 'adset_id', 'adset_name', 'ad_id', 'ad_name', 'placement', 'site_source_name',
    ];

    /** fbclid values are URL-safe tokens; anything else is ignored. */
    public static function validFbclid(?string $v): bool
    {
        return is_string($v) && strlen($v) >= 10 && strlen($v) <= 500 && preg_match('/^[A-Za-z0-9_\-]+$/', $v) === 1;
    }

    public static function validFbp(?string $v): bool
    {
        return is_string($v) && preg_match('/^fb\.[0-9]\.\d{10,13}\.\d+$/', $v) === 1;
    }

    public static function validFbc(?string $v): bool
    {
        return is_string($v) && strlen($v) <= 600 && preg_match('/^fb\.[0-9]\.\d{10,13}\.[A-Za-z0-9_\-]+$/', $v) === 1;
    }

    public static function validVisitorId(?string $v): bool
    {
        return is_string($v) && Str::isUuid($v);
    }

    public static function visitorId(Request $request): ?string
    {
        $v = $request->cookie(self::VISITOR_COOKIE) ?? $request->attributes->get('hh_vid');

        return self::validVisitorId($v) ? $v : null;
    }

    public static function fbp(Request $request): ?string
    {
        $v = $request->cookie('_fbp');

        return self::validFbp($v) ? $v : null;
    }

    /** Prefer the Pixel's own _fbc cookie, then the value we derived from a real fbclid. */
    public static function fbc(Request $request): ?string
    {
        foreach ([$request->cookie('_fbc'), $request->cookie(self::FBC_COOKIE), $request->session()->get('attr.fbc')] as $v) {
            if (self::validFbc($v)) {
                return $v;
            }
        }

        return null;
    }

    /** Meta's documented format for a click ID captured from the landing URL. */
    public static function fbcFromFbclid(string $fbclid): string
    {
        return 'fb.1.'.((int) floor(microtime(true) * 1000)).'.'.$fbclid;
    }

    public static function utm(Request $request): array
    {
        return array_filter((array) $request->session()->get('attr.utm', []));
    }

    /** Everything we persist with an order / failed order. */
    public static function forOrder(Request $request): array
    {
        $marketing = Consent::allowsMarketing($request);

        return [
            'visitor_id' => self::visitorId($request),
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
            'fbp' => $marketing ? self::fbp($request) : null,
            'fbc' => $marketing ? self::fbc($request) : null,
            'utm' => self::utm($request) ?: null,
            'landing_url' => $request->session()->get('attr.landing_url'),
            'referrer' => $request->session()->get('attr.referrer'),
            'marketing_consent' => $marketing,
        ];
    }
}
