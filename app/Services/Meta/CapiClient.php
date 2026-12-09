<?php

namespace App\Services\Meta;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Thin Conversions API client. The access token is sent in the POST body, never in the URL or logs. */
class CapiClient
{
    /** @return array{ok:bool, retryable:bool, status:?int, body:?array, error:?string} */
    public function send(array $events, string $pixelId, string $token, ?string $testCode, string $version = 'v24.0'): array
    {
        $url = sprintf('https://graph.facebook.com/%s/%s/events', $version, rawurlencode($pixelId));
        $body = ['data' => $events, 'access_token' => $token];
        if ($testCode) {
            $body['test_event_code'] = $testCode;
        }

        try {
            $res = Http::asJson()->acceptJson()->timeout(15)->connectTimeout(5)->post($url, $body);
        } catch (ConnectionException $e) {
            return ['ok' => false, 'retryable' => true, 'status' => null, 'body' => null, 'error' => 'Connection error: '.$this->scrub($e->getMessage(), $token)];
        }

        $json = $res->json();
        if ($res->successful() && isset($json['events_received'])) {
            return ['ok' => true, 'retryable' => false, 'status' => $res->status(), 'body' => $json, 'error' => null];
        }

        $err = $json['error'] ?? [];
        $code = (int) ($err['code'] ?? 0);
        $message = trim(($err['message'] ?? 'HTTP '.$res->status()).(isset($err['error_user_msg']) ? ' — '.$err['error_user_msg'] : ''));
        // Transient per Meta docs: 1/2 (unknown/temporary), 4/17/32/613 (rate limits), 5xx.
        $retryable = $res->serverError() || $res->status() === 429 || in_array($code, [1, 2, 4, 17, 32, 341, 613], true)
            || (bool) ($err['is_transient'] ?? false);

        return ['ok' => false, 'retryable' => $retryable, 'status' => $res->status(), 'body' => $json, 'error' => $this->scrub("[{$code}] {$message}", $token)];
    }

    private function scrub(string $text, string $token): string
    {
        return $token !== '' ? str_replace($token, '[token]', $text) : $text;
    }
}
