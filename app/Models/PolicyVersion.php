<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PolicyVersion extends Model
{
    use HasUuids;

    protected $table = 'policies';

    protected $fillable = ['tenant_id', 'property_id', 'version', 'effective_at', 'cancellation_terms', 'house_rules'];

    protected function casts(): array
    {
        return ['effective_at' => 'datetime'];
    }
}
