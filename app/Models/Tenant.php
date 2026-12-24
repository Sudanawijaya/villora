<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    use HasUuids;

    protected $table = 'tenants';

    protected $fillable = ['name', 'slug', 'status', 'currency'];

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }
}
