<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Key/value settings; read through App\Services\Settings\SettingsRepository. */
class Setting extends Model
{
    protected $fillable = ['key', 'value', 'description', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
