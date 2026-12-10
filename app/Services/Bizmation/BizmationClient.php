<?php

namespace App\Services\Bizmation;

use App\Models\BizmationLog;
use App\Models\FailedOrder;
use App\Models\Order;
use App\Support\Phone;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Bizmation API (per "BizMation API" documentation):
 *   POST {base}/api/orders/store      – create order
 *   POST {base}/api/orders/custom-ft  – failed / incomplete order
 * Auth: Authorization: Bearer API_ACCESS_TOKEN. Response format is not
 * documented, so outcomes are classified defensively (see classify()).
 */
class BizmationClient
{
    public const OUTCOME_SUCCESS = 'success';            // accepted
    public const OUTCOME_FAILED = 'failed';              // definitively rejected (4xx / success=false)
    public const OUTCOME_UNCERTAIN = 'uncertain';        // may or may not exist at Bizmation (timeout, 5xx)
    public const OUTCOME_CONNECTION = 'connection_error'; // request never reached Bizmation – safe to retry

    public function __construct(private Settings $settings) {}

    public function configured(): bool
    {
        return $this->settings->has('bizmation.access_token') && $this->settings->get('bizmation.inventory_id') !== null
            && $this->settings->get('bizmation.inventory_id') !== '';
    }

    public function orderPayload(Order $order): array
    {
        $order->loadMissing('items.product');
        // Call-centre context: where the customer came from and what they watched/read.
        $behaviour = app(\App\Services\VisitorService::class)->summaryLine($order->visitor_id);
        $note = trim('Web order '.$order->order_number.($order->note ? ' | '.$order->note : '').($behaviour ? ' | '.$behaviour : ''));

        return array_filter([
            'uu_id' => $order->visitor_id ?: $order->public_token,
            'name' => $order->customer_name,
            'address' => $order->customer_address,
            'mobile_number' => Phone::normalize($order->customer_phone),
            'inventory_id' => $this->inventoryId(),
            'delivery_charge' => (float) $order->delivery_charge,
            'discount' => (float) $order->discount,
            'check_duplicate_order' => $this->checkDuplicate(),
            'user_ip' => $order->ip_address,
            'user_agent' => $order->user_agent,
            'note' => $note,
            'url' => $order->landing_url,
            'order_items' => $order->items->map(fn ($i) => array_filter([
                'type' => $this->itemType(),
                'product_title' => $i->product?->bizmation_title ?: $i->product_name,
                'price' => (float) $i->unit_price,
                'quantity' => (int) $i->quantity,
                'attributes' => $i->package_name ? 'Package::'.$this->attr($i->package_name).',,' : null,
            ], fn ($v) => $v !== null))->values()->all(),
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function failedOrderPayload(FailedOrder $f): array
    {
        $title = $f->product?->bizmation_title ?: ($f->product_name ?: 'Unknown product');

        return array_filter([
            'uid' => $f->visitor_id ?: $f->draft_key,
            'inventory_id' => $this->inventoryId(),
            'shipping_name' => $f->customer_name,
            'shipping_mobile_number' => Phone::normalize($f->customer_phone),
            'shipping_address' => $f->customer_address,
            // documented type is string
            'shipping_charge' => (string) (0 + (float) $f->delivery_charge),
            'product_datas' => [array_filter([
                'type' => $this->itemType(),
                'product_title' => $title,
                'selling_price' => (float) $f->unit_price,
                'quantity' => max(1, (int) $f->quantity),
                'attributes' => $f->package_name ? 'Package::'.$this->attr($f->package_name).',,' : null,
            ], fn ($v) => $v !== null)],
            'user_ip' => $f->ip_address,
            'user_agent' => $f->user_agent,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** @return array{outcome:string, status:?int, body:?string, external_id:?string, error:?string} */
    public function createOrder(Order $order): array
    {
        return $this->post('/api/orders/store', $this->orderPayload($order), $order);
    }

    /** @return array{outcome:string, status:?int, body:?string, external_id:?string, error:?string} */
    public function createFailedOrder(FailedOrder $failed): array
    {
        return $this->post('/api/orders/custom-ft', $this->failedOrderPayload($failed), $failed);
    }

    private function post(string $path, array $payload, Model $loggable): array
    {
        $url = 'https://api.bizmation.io'.$path; // fixed by the Bizmation API documentation
        $token = (string) $this->settings->get('bizmation.access_token');
        $started = microtime(true);
        $status = null;
        $body = null;

        try {
            $res = Http::withToken($token)->acceptJson()->asJson()
                ->timeout((int) $this->settings->get('bizmation.timeout', 20))->connectTimeout(8)
                ->post($url, $payload);
            $status = $res->status();
            $body = $res->body();
            $result = $this->classify($res->status(), $res->json(), $body);
        } catch (ConnectionException $e) {
            $msg = str_replace($token, '[token]', $e->getMessage());
            // cURL 28 = timeout after the request may have been received → uncertain.
            $outcome = (str_contains($msg, 'cURL error 28') || stripos($msg, 'timed out') !== false)
                && ! str_contains($msg, 'Connection timed out after') && ! str_contains($msg, 'Resolving timed out') ? self::OUTCOME_UNCERTAIN : self::OUTCOME_CONNECTION;
            $result = ['outcome' => $outcome, 'external_id' => null, 'error' => Str::limit($msg, 500)];
        }

        BizmationLog::create([
            'loggable_type' => $loggable->getMorphClass(),
            'loggable_id' => $loggable->getKey(),
            'endpoint' => $path,
            'request_payload' => $this->redact($payload),
            'http_status' => $status,
            'response_body' => $body !== null ? Str::limit($body, 5000) : null,
            'outcome' => $result['outcome'],
            'error' => $result['error'],
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);

        return $result + ['status' => $status, 'body' => $body];
    }

    /** @return array{outcome:string, external_id:?string, error:?string} */
    public function classify(int $status, mixed $json, ?string $raw): array
    {
        if ($status >= 200 && $status < 300) {
            $flag = is_array($json) ? ($json['success'] ?? $json['status'] ?? null) : null;
            $explicitFailure = $flag === false || (is_string($flag) && in_array(strtolower($flag), ['false', 'error', 'failed', 'fail'], true));
            if ($explicitFailure) {
                return ['outcome' => self::OUTCOME_FAILED, 'external_id' => null, 'error' => $this->message($json) ?: 'Bizmation reported failure'];
            }

            return ['outcome' => self::OUTCOME_SUCCESS, 'external_id' => $this->externalId($json), 'error' => null];
        }
        if ($status === 429) {
            return ['outcome' => self::OUTCOME_CONNECTION, 'external_id' => null, 'error' => 'Rate limited (429)'];
        }
        if ($status >= 400 && $status < 500) {
            return ['outcome' => self::OUTCOME_FAILED, 'external_id' => null, 'error' => "HTTP {$status}: ".($this->message($json) ?: Str::limit((string) $raw, 300))];
        }

        return ['outcome' => self::OUTCOME_UNCERTAIN, 'external_id' => null, 'error' => "HTTP {$status}: ".Str::limit((string) $raw, 300)];
    }

    private function externalId(mixed $json): ?string
    {
        if (! is_array($json)) {
            return null;
        }
        foreach (['data.order_id', 'data.id', 'data.invoice_id', 'data.reference_no', 'data.order.id', 'order_id', 'invoice_id', 'reference_no', 'id'] as $path) {
            $v = Arr::get($json, $path);
            if (is_scalar($v) && $v !== '') {
                return (string) $v;
            }
        }

        return null;
    }

    private function message(mixed $json): ?string
    {
        if (! is_array($json)) {
            return null;
        }
        $m = $json['message'] ?? $json['error'] ?? null;
        if (isset($json['errors']) && is_array($json['errors'])) {
            $m = trim(($m ? $m.' ' : '').json_encode($json['errors'], JSON_UNESCAPED_UNICODE));
        }

        return is_string($m) ? Str::limit($m, 500) : null;
    }

    /** Logs keep the request shape but not the customer's personal data. */
    private function redact(array $payload): array
    {
        foreach (['name', 'shipping_name'] as $k) {
            if (isset($payload[$k])) {
                $payload[$k] = mb_substr($payload[$k], 0, 1).'***';
            }
        }
        foreach (['mobile_number', 'shipping_mobile_number'] as $k) {
            if (isset($payload[$k])) {
                $payload[$k] = Phone::mask($payload[$k]);
            }
        }
        foreach (['address', 'shipping_address'] as $k) {
            if (isset($payload[$k])) {
                $payload[$k] = '[redacted]';
            }
        }
        unset($payload['user_ip']);

        return $payload;
    }

    private function inventoryId(): int|string
    {
        $v = (string) $this->settings->get('bizmation.inventory_id');

        return ctype_digit($v) ? (int) $v : $v;
    }

    private function itemType(): string
    {
        return (string) $this->settings->get('bizmation.item_type', 'Title');
    }

    private function checkDuplicate(): string
    {
        return strtolower((string) $this->settings->get('bizmation.check_duplicate', 'No')) === 'yes' ? 'Yes' : 'No';
    }

    /** "::" and ",," are delimiters in Bizmation's attributes format. */
    private function attr(string $v): string
    {
        return trim(str_replace([':', ','], ' ', $v));
    }
}
