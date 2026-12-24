<?php

namespace App\Domain\Catalog;

use App\Domain\Identity\TenantAccess;
use App\Models\AuditEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class CatalogAudit
{
    public static function record(TenantAccess $access, string $action, Model $entity, array $safeChanges = []): void
    {
        AuditEvent::create([
            'tenant_id' => $access->tenant->id,
            'actor_id' => $access->membership->user_id,
            'action' => $action,
            'entity_type' => class_basename($entity),
            'entity_id' => $entity->getKey(),
            'safe_changes' => $safeChanges,
            'occurred_at' => now(),
            'request_id' => (string) Str::uuid(),
        ]);
    }
}
