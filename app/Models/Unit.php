<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends Model
{
    use HasUuids;

    protected $table = 'units';

    protected $fillable = ['tenant_id', 'property_id', 'code', 'name', 'description', 'max_guests', 'base_rate_idr', 'cleaning_status', 'active_from', 'active_until', 'published_at', 'safety_hold'];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(Rate::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class, 'unit_amenities')->withPivot('tenant_id');
    }

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'safety_hold' => 'boolean'];
    }
}
