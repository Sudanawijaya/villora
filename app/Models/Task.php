<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use HasUuids;

    protected $fillable = ['tenant_id', 'unit_id', 'reservation_id', 'kind', 'instructions', 'assigned_membership_id', 'status', 'due_at', 'started_at', 'completed_at', 'completed_by', 'reviewed_by', 'version'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime'];
    }
}
