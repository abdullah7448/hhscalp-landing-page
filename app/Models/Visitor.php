<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A browser identified by its first-party visitor ID, with running totals for the dashboard. */
class Visitor extends Model
{
    public const STATUSES = ['browsing' => 'Browsing', 'failed' => 'Failed order', 'completed' => 'Completed'];

    public const SECTIONS = [
        'hero' => 'Hero', 'symptoms' => 'লক্ষণ', 'efficacy' => 'কার্যকারিতা', 'videos' => 'ভিডিও রিভিউ',
        'reviews' => 'রিভিউ', 'certs' => 'সার্টিফিকেট', 'package' => 'অফার প্যাকেজ', 'order' => 'অর্ডার ফর্ম', 'contact' => 'যোগাযোগ',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'first_utm' => 'array',
            'video_watch' => 'array',
            'section_times' => 'array',
            'last_utm' => 'array',
            'has_fbclid' => 'boolean',
            'form_started' => 'boolean',
            'identified_at' => 'datetime',
            'last_click_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(VisitorEvent::class);
    }

    /** Ad the visitor came from (ad_name URL parameter, else utm_content). */
    public function adLabel(): ?string
    {
        return ($this->last_utm['ad_name'] ?? null) ?: ($this->utm_content ?: ($this->last_utm['ad_id'] ?? null));
    }

    public function campaignLabel(): ?string
    {
        return $this->utm_campaign ?: (($this->last_utm['campaign_name'] ?? null) ?: (($this->last_utm['utm_campaign'] ?? null) ?: ($this->last_utm['campaign_id'] ?? null)));
    }

    public function isReturning(): bool
    {
        return $this->visits > 1;
    }

    public function sectionLabel(?string $key = null): ?string
    {
        $key ??= $this->last_section;

        return $key ? (self::SECTIONS[$key] ?? $key) : null;
    }

    public function videoTime(): string
    {
        return self::duration((int) $this->video_seconds);
    }

    public function timeOnSite(): string
    {
        return self::duration((int) $this->time_spent);
    }

    /** 75 → "1:15", 3725 → "1:02:05", 0 → "—" */
    public static function duration(int $s): string
    {
        if ($s <= 0) {
            return '—';
        }

        return $s >= 3600 ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60) : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
    }

    /** Videos watched, most watched first: [['id','title','seconds','percent'], ...] */
    public function videos(): array
    {
        $out = [];
        foreach ((array) ($this->video_watch ?? []) as $id => $r) {
            $out[] = ['id' => (string) $id, 'title' => $r['t'] ?? null, 'seconds' => (int) ($r['s'] ?? 0), 'percent' => (int) ($r['p'] ?? 0)];
        }
        usort($out, fn ($a, $b) => $b['seconds'] <=> $a['seconds']);

        return $out;
    }

    /** Seconds per section in page order (only sections with time). */
    public function sectionTimes(): array
    {
        $t = (array) ($this->section_times ?? []);

        return array_filter(array_map(fn ($k) => (int) ($t[$k] ?? 0), array_combine(array_keys(self::SECTIONS), array_keys(self::SECTIONS))));
    }

    /** Other browsers / devices of the same customer (same phone). */
    public function sameCustomer()
    {
        return $this->phone ? self::where('phone', $this->phone)->whereKeyNot($this->id)->latest('last_seen_at')->limit(10)->get() : collect();
    }

    public function sourceLabel(): string
    {
        if ($this->utm_source) {
            return $this->utm_source;
        }
        if ($this->has_fbclid) {
            return 'facebook';
        }

        return $this->referrer ? (string) parse_url($this->referrer, PHP_URL_HOST) : 'direct';
    }
}
