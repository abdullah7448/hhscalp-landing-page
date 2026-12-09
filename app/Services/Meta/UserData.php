<?php

namespace App\Services\Meta;

use App\Support\Attribution;
use App\Support\Phone;

/**
 * Builds Conversions API user_data following Meta's normalization rules:
 *  - em/ph/fn/ln/ct/st/zp/country/external_id: trimmed, lowercased, SHA-256 hashed (once)
 *  - fbp/fbc/client_ip_address/client_user_agent: sent as-is (never hashed)
 * Empty or invalid values are omitted entirely.
 */
class UserData
{
    /** Name tokens that are honorifics rather than names. */
    private const NAME_PREFIXES = ['md', 'mohammad', 'mohammed', 'muhammad', 'mst', 'mrs', 'mr', 'ms', 'dr', 'মোঃ', 'মো', 'মোছাঃ', 'মোসাঃ', 'মিসেস', 'ডাঃ'];

    public static function hash(string $normalized): string
    {
        return hash('sha256', $normalized);
    }

    public static function normalizeName(?string $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $v = mb_strtolower(trim($v), 'UTF-8');
        // Remove punctuation/symbols but keep letters (any script, incl. Bengali vowel signs) and spaces.
        $v = preg_replace('/[^\p{L}\p{M}\s]/u', '', $v);
        $v = trim(preg_replace('/\s+/u', ' ', $v));

        return $v === '' ? null : $v;
    }

    /** @return array{0:?string,1:?string} [first, last] */
    public static function splitName(?string $full): array
    {
        $norm = self::normalizeName($full);
        if (! $norm) {
            return [null, null];
        }
        $parts = array_values(array_filter(explode(' ', $norm), fn ($p) => ! in_array($p, self::NAME_PREFIXES, true)));
        if (! $parts) {
            return [null, null];
        }
        $first = $parts[0];
        $last = count($parts) > 1 ? $parts[count($parts) - 1] : null;

        return [$first, $last];
    }

    /**
     * @param  array{name?:?string, phone?:?string, email?:?string, external_id?:?string,
     *               fbp?:?string, fbc?:?string, ip?:?string, user_agent?:?string, country?:?string}  $in
     */
    public static function build(array $in): array
    {
        $out = [];

        if (! empty($in['email']) && filter_var(trim($in['email']), FILTER_VALIDATE_EMAIL)) {
            $out['em'] = [self::hash(mb_strtolower(trim($in['email'])))];
        }
        if ($ph = Phone::toMeta($in['phone'] ?? null)) {
            $out['ph'] = [self::hash($ph)];
        }
        [$fn, $ln] = self::splitName($in['name'] ?? null);
        if ($fn) {
            $out['fn'] = [self::hash($fn)];
        }
        if ($ln) {
            $out['ln'] = [self::hash($ln)];
        }
        $country = strtolower(trim((string) ($in['country'] ?? '')));
        if (preg_match('/^[a-z]{2}$/', $country)) {
            $out['country'] = [self::hash($country)];
        }
        if (! empty($in['external_id'])) {
            $out['external_id'] = [self::hash(mb_strtolower(trim($in['external_id'])))];
        }
        if (Attribution::validFbp($in['fbp'] ?? null)) {
            $out['fbp'] = $in['fbp'];
        }
        if (Attribution::validFbc($in['fbc'] ?? null)) {
            $out['fbc'] = $in['fbc'];
        }
        if (! empty($in['ip']) && filter_var($in['ip'], FILTER_VALIDATE_IP)) {
            $out['client_ip_address'] = $in['ip'];
        }
        if (! empty($in['user_agent'])) {
            $out['client_user_agent'] = $in['user_agent'];
        }

        return $out;
    }

    /**
     * Advanced-matching object for the browser Pixel (fbq('init', id, {...})).
     * Values are pre-hashed so raw PII never appears in page source.
     */
    public static function forPixel(array $in): array
    {
        $u = self::build($in);
        $out = [];
        foreach (['ph', 'fn', 'ln', 'country', 'external_id', 'em'] as $k) {
            if (isset($u[$k][0])) {
                $out[$k] = $u[$k][0];
            }
        }

        return $out;
    }
}
