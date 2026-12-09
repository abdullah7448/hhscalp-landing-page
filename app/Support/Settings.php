<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Store settings. A value saved in Admin → Settings wins; otherwise the
 * default from config/store.php (which reads .env) is used.
 * Secrets (config store.secret_keys) are encrypted in the database and are
 * never rendered back to the browser.
 */
class Settings
{
    private ?array $saved = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $saved = $this->saved()[$key] ?? null;
        if ($saved !== null && $saved !== '') {
            return $saved;
        }
        $v = config('store.defaults', [])[$key] ?? null; // keys contain dots: read the array directly

        return ($v === null || $v === '') ? $default : $v;
    }

    public function bool(string $key): bool
    {
        return filter_var($this->get($key, false), FILTER_VALIDATE_BOOLEAN);
    }

    public function has(string $key): bool
    {
        $v = $this->get($key);

        return $v !== null && $v !== '';
    }

    public function isSecret(string $key): bool
    {
        return in_array($key, config('store.secret_keys', []), true);
    }

    /** Last 4 characters of a secret, for "saved (…1234)" hints. */
    public function masked(string $key): ?string
    {
        $v = (string) $this->get($key, '');

        return $v === '' ? null : '…'.substr($v, -4);
    }

    /** Persist values from the admin panel. Null or '' removes the saved value (falls back to .env). */
    public function save(array $values): void
    {
        foreach ($values as $key => $value) {
            if ($value === null || $value === '') {
                Setting::where('key', $key)->delete();
                continue;
            }
            $value = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            $secret = $this->isSecret($key);
            Setting::updateOrCreate(['key' => $key], [
                'value' => $secret ? Crypt::encryptString($value) : $value,
                'is_encrypted' => $secret,
            ]);
        }
        $this->saved = null;
    }

    /** Runtime override, not persisted (tests, tinker). */
    public function set(string $key, mixed $value): void
    {
        $all = config('store.defaults', []);
        $all[$key] = $value;
        config(['store.defaults' => $all]);
        unset($this->saved[$key]);
    }

    public function setMany(array $values): void
    {
        foreach ($values as $k => $v) {
            $this->set($k, $v);
        }
    }

    private function saved(): array
    {
        if ($this->saved !== null) {
            return $this->saved;
        }
        $this->saved = [];
        try {
            foreach (Setting::all(['key', 'value', 'is_encrypted']) as $s) {
                try {
                    $this->saved[$s->key] = $s->is_encrypted ? Crypt::decryptString((string) $s->value) : $s->value;
                } catch (DecryptException) {
                    // APP_KEY changed: ignore the unreadable value, .env/default applies
                }
            }
        } catch (\Throwable) {
            // settings table not migrated yet
        }

        return $this->saved;
    }
}
