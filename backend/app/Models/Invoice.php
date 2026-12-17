<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentTerms;
use App\Models\Concerns\HasStatusHistory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
{
    use HasFactory, HasStatusHistory, SoftDeletes;

    protected $fillable = [
        'invoice_no', 'invoice_date', 'customer_id', 'customer_address_id', 'amount', 'payment_terms', 'batch_id',
        'status', 'delivery_date', 'due_date', 'remarks', 'custom_fields', 'imported_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date:Y-m-d',
            'delivery_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'imported_at' => 'immutable_datetime',
            'amount' => 'decimal:2',
            'custom_fields' => 'array',
            'status' => InvoiceStatus::class,
            'payment_terms' => PaymentTerms::class,
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'customer_address_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('line_no');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(DeliveryJob::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(UploadBatch::class, 'batch_id');
    }

    public function invoiceReturn(): HasOne
    {
        return $this->hasOne(InvoiceReturn::class);
    }

    public function cashCollections(): HasMany
    {
        return $this->hasMany(CashCollection::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
