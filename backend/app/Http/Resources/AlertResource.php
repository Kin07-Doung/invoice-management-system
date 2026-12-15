<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AlertResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'message' => $this->message,
            'entity_type' => $this->entity_type,
            'entity_id' => $this->entity_id,
            'recipient_role' => $this->recipient_role,
            'recipient_user_id' => $this->recipient_user_id,
            'sent_via' => $this->sent_via,
            'sent_at' => $this->sent_at,
            'resolved_at' => $this->resolved_at,
        ];
    }
}
