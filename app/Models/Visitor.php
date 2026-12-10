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
        return ($this->last_utm['campaign_name'] ?? null) ?: (($this->last_utm['utm_campaign'] ?? null) ?: ($this->last_utm['campaign_id'] ?? null));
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
        $s = (int) $this->video_seconds;

        return $s ? sprintf('%d:%02d', intdiv($s, 60), $s % 60) : '—';
    }
}
