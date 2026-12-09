<?php

namespace App\Services\Bizmation;

use App\Models\FailedOrder;
use App\Models\Order;
use App\Support\Settings;

/**
 * Sync state machine shared by orders and failed orders:
 *   pending → syncing → synced | failed | uncertain
 * Runs synchronously while the customer places the order (no queue).
 * The outcome is shown in the admin next to each order. "uncertain" (timeout / 5xx)
 * means Bizmation may already have it.
 */
class BizmationSync
{
    public function __construct(private BizmationClient $client, private Settings $settings) {}

    /** @return string resulting bizmation_status */
    public function syncOrder(Order $order, bool $force = false): string
    {
        return $this->run($order, $force, fn () => $this->client->createOrder($order), 'bizmation_order_id');
    }

    public function syncFailedOrder(FailedOrder $failed, bool $force = false): string
    {
        if (! $this->settings->bool('bizmation.send_failed_orders')) {
            $failed->update(['bizmation_status' => 'disabled', 'bizmation_last_error' => 'Sending failed orders is disabled in settings']);

            return 'disabled';
        }

        return $this->run($failed, $force, fn () => $this->client->createFailedOrder($failed), 'bizmation_reference');
    }

    private function run(Order|FailedOrder $model, bool $force, callable $send, string $idColumn): string
    {
        if (! $this->settings->bool('bizmation.enabled') || ! $this->client->configured()) {
            if ($model->bizmation_status !== 'synced') {
                $model->update(['bizmation_status' => 'disabled', 'bizmation_last_error' => 'Bizmation integration disabled or not configured']);
            }

            return $model->bizmation_status;
        }

        $allowed = ['pending', 'failed', 'disabled'];
        if ($force) {
            $allowed[] = 'uncertain';
        }
        // Atomic claim prevents two workers / admin clicks from sending the same order twice.
        $claimed = $model->newQuery()->whereKey($model->getKey())->whereIn('bizmation_status', $allowed)
            ->update(['bizmation_status' => 'syncing', 'updated_at' => now()]);
        if (! $claimed) {
            return $model->fresh()->bizmation_status;
        }
        $model->refresh();

        $r = $send();
        $status = match ($r['outcome']) {
            BizmationClient::OUTCOME_SUCCESS => 'synced',
            BizmationClient::OUTCOME_FAILED => 'failed',
            BizmationClient::OUTCOME_UNCERTAIN => 'uncertain',
            default => 'failed', // connection error: request never reached Bizmation
        };

        $model->update(array_filter([
            'bizmation_status' => $status,
            'bizmation_attempts' => $model->bizmation_attempts + 1,
            'bizmation_last_error' => $r['error'],
            $idColumn => $r['external_id'] ?? null,
            'bizmation_synced_at' => $status === 'synced' ? now() : null,
        ], fn ($v, $k) => $v !== null || $k === 'bizmation_last_error', ARRAY_FILTER_USE_BOTH));

        return $status;
    }
}
