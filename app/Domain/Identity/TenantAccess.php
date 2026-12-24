<?php

namespace App\Domain\Identity;

use App\Models\Membership;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class TenantAccess
{
    public function __construct(public readonly Tenant $tenant, public readonly Membership $membership) {}

    public static function resolve(User $user, string $slug): self
    {
        $membership = Membership::query()
            ->where('user_id', $user->id)->where('status', 'active')
            ->whereHas('tenant', fn (Builder $query) => $query->where('slug', $slug)->where('status', 'active'))
            ->with('tenant')->firstOrFail();

        return new self($membership->tenant, $membership);
    }

    public function owner(): bool
    {
        return $this->membership->role === 'owner';
    }

    public function readsCatalog(): bool
    {
        return in_array($this->membership->role, ['owner', 'manager', 'receptionist'], true);
    }

    public function editsCatalog(): bool
    {
        return in_array($this->membership->role, ['owner', 'manager'], true);
    }

    public function properties(): Builder
    {
        $query = Property::query()->where('tenant_id', $this->tenant->id);
        if (! $this->owner()) {
            $query->whereIn('id', $this->membership->assignments()->where('tenant_id', $this->tenant->id)->select('property_id'));
        }

        return $query;
    }

    public function property(string $id): Property
    {
        abort_unless(Str::isUuid($id), 404);

        return $this->properties()->whereKey($id)->firstOrFail();
    }

    public function unit(string $id): Unit
    {
        abort_unless(Str::isUuid($id), 404);

        return Unit::query()->where('tenant_id', $this->tenant->id)
            ->whereIn('property_id', $this->properties()->select('id'))->whereKey($id)->firstOrFail();
    }
}
