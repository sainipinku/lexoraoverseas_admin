<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;

class AuditLogger
{
    public function log(
        ?User $actor,
        string $action,
        string $recordType,
        ?int $recordId,
        string $recordLabel,
        string $summary,
        ?array $beforeValues = null,
        ?array $afterValues = null,
        ?int $houseId = null,
        ?string $ipAddress = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'System',
            'actor_role' => $actor?->role?->label() ?? 'System',
            'action' => $action,
            'record_type' => $recordType,
            'record_id' => $recordId,
            'record_label' => $recordLabel,
            'house_id' => $houseId,
            'summary' => $summary,
            'before_values' => $beforeValues,
            'after_values' => $afterValues,
            'ip_address' => $ipAddress ?? request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
