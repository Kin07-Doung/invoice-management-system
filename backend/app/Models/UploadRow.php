<?php

namespace App\Models;

use App\Enums\UploadRowStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UploadRow extends Model
{
    protected $fillable = ['batch_id', 'row_number', 'invoice_no', 'raw_json', 'mapped_json', 'status', 'error_messages', 'invoice_id'];

    protected function casts(): array
    {
        return [
            'status' => UploadRowStatus::class,
            'raw_json' => 'array',
            'mapped_json' => 'array',
            'error_messages' => 'array',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(UploadBatch::class, 'batch_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }
}
