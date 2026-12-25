<?php

namespace App\Http\Resources;

use App\Services\Upload\FixSuggestionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UploadBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'file_name' => $this->file_name,
            'status' => $this->status?->value,
            'total_rows' => (int) $this->total_rows,
            'ok_rows' => (int) $this->ok_rows,
            'error_rows' => (int) $this->error_rows,
            'duplicate_rows' => (int) $this->duplicate_rows,
            'hold_rows' => (int) $this->hold_rows,
            'invoices_created' => (int) $this->invoices_created,
            'progress_pct' => (int) $this->progress_pct,
            'failure_message' => $this->failure_message,
            'column_matches' => $this->column_matches,
            'code_fixes' => $this->code_fixes,
            'ai_enabled' => app(FixSuggestionService::class)->enabled(),
            'excel_mapping_id' => $this->excel_mapping_id,
            'mapping' => new ExcelMappingResource($this->whenLoaded('mapping')),
            'uploaded_by' => $this->uploaded_by,
            'uploader' => new UserResource($this->whenLoaded('uploader')),
            'confirmed_at' => $this->confirmed_at,
            'created_at' => $this->created_at,
        ];
    }
}
