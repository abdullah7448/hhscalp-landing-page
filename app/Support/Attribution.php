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
    public const UTM_COOKIE = 'hh_utm';
    public const UTM_DAYS = 30; // an order is credited to the last ad visit within this many days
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

    /**
     * UTM for an order: this visit's, else the last ad visit remembered in the browser
     * (customers often click an ad, leave, and come back directly to order).
     */
    public static function orderUtm(Request $request): array
    {
        if ($utm = self::utm($request)) {
            return $utm;
        }
        // Came from a newer ad click that had no URL parameters: the older campaign would be wrong.
        if (! Consent::allowsMarketing($request) || self::hasFbclid($request->session()->get('attr.landing_url'))) {
            return [];
        }
        $saved = json_decode((string) $request->cookie(self::UTM_COOKIE), true);

        return is_array($saved) ? array_filter(array_intersect_key($saved, array_flip(self::UTM_KEYS)), fn ($v) => is_string($v) && $v !== '') : [];
    }

    public static function hasFbclid(?string $url): bool
    {
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);

        return self::validFbclid(is_string($query['fbclid'] ?? null) ? $query['fbclid'] : null);
    }

    /** Readable ad columns of an order. @param array{utm?:?array, landing_url?:?string, referrer?:?string} $attr */
    public static function labels(array $attr): array
    {
        $utm = (array) ($attr['utm'] ?? []);
        $pick = function (string ...$keys) use ($utm): ?string {
            foreach ($keys as $k) {
                if (is_string($utm[$k] ?? null) && trim($utm[$k]) !== '') {
                    return Str::limit(trim($utm[$k]), 150, '');
                }
            }

            return null;
        };
        $host = parse_url((string) ($attr['referrer'] ?? ''), PHP_URL_HOST) ?: null;

        return [
            'ad_source' => $pick('utm_source', 'site_source_name') ?? (self::hasFbclid($attr['landing_url'] ?? null) ? 'facebook' : ($host ? Str::limit($host, 150, '') : 'direct')),
            'ad_campaign' => $pick('campaign_name', 'utm_campaign', 'campaign_id', 'utm_id'),
            'ad_adset' => $pick('adset_name', 'utm_term', 'adset_id'),
            'ad_name' => $pick('ad_name', 'ad_id'),
            'ad_content' => $pick('utm_content'),
            'ad_placement' => $pick('placement'),
        ];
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
            'utm' => self::orderUtm($request) ?: null,
            'landing_url' => $request->session()->get('attr.landing_url'),
            'referrer' => $request->session()->get('attr.referrer'),
            'marketing_consent' => $marketing,
        ];
    }
}
