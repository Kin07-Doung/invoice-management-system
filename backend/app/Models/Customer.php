<?php

namespace App\Models;

use App\Enums\PaymentTerms;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'customer_code', 'name', 'phone', 'telegram_chat_id', 'payment_terms', 'credit_days', 'credit_limit',
        'default_receiving_start', 'default_receiving_end', 'delivery_days', 'salesperson_id', 'active', 'custom_fields', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_terms' => PaymentTerms::class,
            'credit_days' => 'integer',
            'credit_limit' => 'decimal:2',
            'delivery_days' => 'array',
            'active' => 'boolean',
            'custom_fields' => 'array',
        ];
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function defaultAddress(): HasOne
    {
        return $this->hasOne(CustomerAddress::class)->where('is_default', true);
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return list<int> ISO weekdays the customer accepts deliveries ([] = any working day). */
    public function allowedWeekdays(): array
    {
        return array_values(array_map('intval', $this->delivery_days ?? []));
    }
}
