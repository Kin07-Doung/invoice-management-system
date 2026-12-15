<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdempotencyKey extends Model
{
    public $timestamps = false;

    protected $fillable = ['key', 'user_id', 'endpoint', 'response_code', 'response_json', 'created_at'];

    protected function casts(): array
    {
        return ['response_json' => 'array', 'created_at' => 'datetime'];
    }
}
