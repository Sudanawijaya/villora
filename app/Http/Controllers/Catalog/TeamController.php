<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Catalog\CatalogAudit;
use App\Domain\Identity\TenantAccess;
use App\Models\Assignment;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class TeamController extends CatalogController
{
    private const ROLES = ['manager', 'receptionist', 'housekeeping', 'maintenance', 'finance'];

    public function index(Request $request): Response
    {
        $a = $this->access($request, 'administer');
        $members = $a->tenant->memberships()
            ->with(['user:id,name,email', 'assignments:id,tenant_id,membership_id,property_id'])
            ->orderBy('role')->orderBy('id')->paginate(20);
        $members->through(fn ($m) => [
            'id' => $m->id, 'name' => $m->user->name, 'email' => $m->user->email,
            'role' => $m->role, 'status' => $m->status,
            'property_ids' => $m->assignments->pluck('property_id'),
        ]);

        return $this->page($request, $a, 'Team', [
            'members' => $members,
            'properties' => $a->properties()->orderBy('name')->get(['id', 'name']),
            'roles' => self::ROLES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $a = $this->access($request, 'administer');
        $email = $request->validate(['email' => ['required', 'email', 'max:254']])['email'];
        $data = $this->validateMembership($request, $a);
        $user = User::where('email', Str::lower($email))->first();
        if (! $user) {
            throw ValidationException::withMessages(['email' => 'Akun belum tersedia. Provisioning akun staf perlu dilakukan terlebih dahulu.']);
        }
        DB::transaction(function () use ($a, $user, $data) {
            $a->tenant->newQuery()->whereKey($a->tenant->id)->lockForUpdate()->firstOrFail();
            if ($a->tenant->memberships()->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'Akun tersebut sudah terdaftar pada bisnis ini.']);
            }
            $m = $a->tenant->memberships()->create(['user_id' => $user->id, 'role' => $data['role'], 'status' => $data['status']]);
            $this->assign($a, $m, $data['property_ids']);
            CatalogAudit::record($a, 'membership.created', $m, ['role' => $m->role, 'status' => $m->status]);
        });

        return back();
    }

    public function update(Request $request, string $tenant, string $member): RedirectResponse
    {
        $a = $this->access($request, 'administer');
        $m = $a->tenant->memberships()->whereKey($member)->firstOrFail();
        abort_if($m->role === 'owner', 403);
        $data = $this->validateMembership($request, $a);
        DB::transaction(function () use ($a, $m, $data) {
            $locked = Membership::whereKey($m->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->role === 'owner', 403);
            $locked->update(['role' => $data['role'], 'status' => $data['status']]);
            $this->assign($a, $locked, $data['property_ids']);
            CatalogAudit::record($a, 'membership.updated', $locked, ['role' => $locked->role, 'status' => $locked->status]);
        });

        return back();
    }

    private function assign(TenantAccess $a, Membership $m, array $ids): void
    {
        $m->assignments()->where('tenant_id', $a->tenant->id)->delete();
        foreach ($ids as $id) {
            Assignment::create(['tenant_id' => $a->tenant->id, 'membership_id' => $m->id, 'property_id' => $id]);
        }
    }

    private function validateMembership(Request $request, TenantAccess $a): array
    {
        return $request->validate([
            'role' => ['required', Rule::in(self::ROLES)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'property_ids' => ['present', 'array', 'max:100'],
            'property_ids.*' => ['required', 'uuid', 'distinct', Rule::exists('properties', 'id')->where('tenant_id', $a->tenant->id)],
        ]);
    }
}
