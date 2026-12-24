<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AuditEvent extends Model
{
    use HasUuids;

    protected $table = 'audit_events';

    protected $fillable = ['tenant_id', 'actor_id', 'action', 'entity_type', 'entity_id', 'safe_changes', 'occurred_at', 'request_id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['safe_changes' => 'array', 'occurred_at' => 'datetime'];
    }
}
