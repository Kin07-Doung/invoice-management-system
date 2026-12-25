<?php

namespace App\Models;

use App\Enums\UploadBatchStatus;
use App\Models\Concerns\HasStatusHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UploadBatch extends Model
{
    use HasStatusHistory;

    protected $fillable = [
        'file_name', 'storage_path', 'excel_mapping_id', 'uploaded_by', 'total_rows', 'ok_rows', 'error_rows',
        'duplicate_rows', 'hold_rows', 'invoices_created', 'status', 'progress_pct', 'failure_message', 'column_matches', 'code_fixes', 'confirmed_at', 'confirmed_by',
    ];

    protected function casts(): array
    {
        return ['status' => UploadBatchStatus::class, 'confirmed_at' => 'datetime', 'column_matches' => 'array', 'code_fixes' => 'array'];
    }

    public function rows(): HasMany
    {
        return $this->hasMany(UploadRow::class, 'batch_id');
    }

    public function mapping(): BelongsTo
    {
        return $this->belongsTo(ExcelMapping::class, 'excel_mapping_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'batch_id');
    }
}
