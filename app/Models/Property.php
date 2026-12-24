<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Property extends Model
{
    use HasUuids;

    protected $table = 'properties';

    protected $fillable = ['tenant_id', 'name', 'slug', 'timezone', 'check_in_time', 'check_out_time', 'address', 'publication_status'];

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function policyVersions(): HasMany
    {
        return $this->hasMany(PolicyVersion::class);
    }
}
