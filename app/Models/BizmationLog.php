<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class BizmationLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['request_payload' => 'array', 'created_at' => 'datetime'];
    }

    public function loggable(): MorphTo
    {
        return $this->morphTo();
    }
}
