<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Admin-saved setting. Secrets are stored encrypted (is_encrypted = true). */
class Setting extends Model
{
    protected $fillable = ['key', 'value', 'is_encrypted'];

    protected function casts(): array
    {
        return ['is_encrypted' => 'boolean'];
    }
}
