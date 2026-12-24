<?php

namespace App\Policies;

use App\Domain\Identity\TenantAccess;
use App\Models\User;

class CatalogPolicy
{
    public function view(User $user, TenantAccess $access): bool
    {
        return $user->id === $access->membership->user_id && $access->readsCatalog();
    }

    public function edit(User $user, TenantAccess $access): bool
    {
        return $this->view($user, $access) && $access->editsCatalog();
    }

    public function administer(User $user, TenantAccess $access): bool
    {
        return $user->id === $access->membership->user_id && $access->owner();
    }
}
