<?php

namespace App\Http\Resources;

use App\Models\AuditLog;
use App\Support\AuditActions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AuditLog
 */
class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->created_at->toIso8601String(),
            // null = sistem (backup/CLI) atau percobaan login tanpa akun.
            'actor' => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'username' => $this->user->username,
            ],
            'action' => $this->action,
            'label' => AuditActions::label($this->action),
            'group' => AuditActions::group($this->action),
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'ip' => $this->ip,
            'payload' => $this->payload,
        ];
    }
}
