<?php

namespace App\Http\Middleware;

use App\Support\Attribution;
use App\Support\Consent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on landing page views. Assigns a first-party visitor ID and preserves
 * ad attribution (fbclid → fbc, UTM tags, landing URL) through checkout.
 * Never overwrites existing values with empty ones.
 */
class CaptureAttribution
{
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $newCookies = [];

        $vid = $request->cookie(Attribution::VISITOR_COOKIE);
        if (! Attribution::validVisitorId($vid)) {
            $vid = (string) Str::uuid();
            $newCookies[] = $this->cookie(Attribution::VISITOR_COOKIE, $vid, 60 * 24 * 3650);
        }
        $request->attributes->set('hh_vid', $vid);

        $marketing = Consent::allowsMarketing($request);
        $fbclid = $request->query('fbclid');
        if ($marketing && Attribution::validFbclid($fbclid)) {
            $current = Attribution::fbc($request);
            // A new click ID means a new ad click: update. Same click ID: keep original timestamp.
            if (! $current || ! str_ends_with($current, '.'.$fbclid)) {
                $fbc = Attribution::fbcFromFbclid($fbclid);
                $session->put('attr.fbc', $fbc);
                $newCookies[] = $this->cookie(Attribution::FBC_COOKIE, $fbc, 60 * 24 * 90);
            }
        }

        $utm = [];
        foreach (Attribution::UTM_KEYS as $k) {
            $v = $request->query($k);
            if (is_string($v) && $v !== '') {
                $utm[$k] = Str::limit(strip_tags($v), 150, '');
            }
        }
        if ($utm) {
            $session->put('attr.utm', $utm);
            if ($marketing) {
                // Survives the session (2 h), so a customer who comes back later to order keeps the campaign.
                $newCookies[] = cookie(Attribution::UTM_COOKIE, json_encode($utm, JSON_UNESCAPED_UNICODE), 60 * 24 * Attribution::UTM_DAYS, '/', null, $request->isSecure(), true, false, 'lax');
            }
        }

        if ($utm || $fbclid || ! $session->has('attr.landing_url')) {
            $session->put('attr.landing_url', Str::limit($request->fullUrl(), 2000, ''));
            $ref = $request->headers->get('referer');
            if ($ref && ! str_starts_with($ref, $request->getSchemeAndHttpHost())) {
                $session->put('attr.referrer', Str::limit($ref, 1000, ''));
            }
        }

        $response = $next($request);
        foreach ($newCookies as $c) {
            $response->headers->setCookie($c);
        }

        return $response;
    }

    private function cookie(string $name, string $value, int $minutes): Cookie
    {
        return cookie($name, $value, $minutes, '/', null, request()->isSecure(), false, false, 'lax');
    }
}
