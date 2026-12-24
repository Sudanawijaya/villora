<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Booking\Reservations;
use App\Domain\Booking\Stay;
use App\Domain\Catalog\CatalogAudit;
use App\Domain\Operations\Report;
use App\Domain\Operations\Visits;
use App\Models\Membership;
use App\Models\Task;
use App\Models\Unit;
use Carbon\CarbonImmutable as Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperationsController extends CatalogController
{
    public function index(Request $request, string $tenant, string $section)
    {
        $a = $this->access($request);
        $report = $section === 'reports';
        $tasks = $section === 'tasks';
        $role = $a->membership->role;
        abort_unless($report ? ($a->editsCatalog() || $role === 'finance') : ($tasks ? ($role !== 'finance') : $a->readsCatalog()), 403);
        $filters = $request->validate(['property' => 'nullable|uuid', 'from' => 'nullable|date_format:Y-m-d|after:1900-01-01|before:9998-01-01', 'to' => 'nullable|date_format:Y-m-d|before:9999-01-01', 'span' => 'nullable|in:7,14']);
        $properties = $a->properties()->orderBy('name')->get(['id', 'name', 'timezone']);
        $props = compact('properties', 'section');
        if (! $properties->count() && empty($filters['property'])) {
            return $this->page($request, $a, 'Operations', $props);
        }
        $p = $a->property($filters['property'] ?? $properties->first()->id);
        $today = now($p->timezone)->toDateString();
        $from = $filters['from'] ?? ($report ? Time::parse($today)->subDays(29)->toDateString() : $today);
        $to = $report ? ($filters['to'] ?? Time::parse($today)->addDay()->toDateString()) : Time::parse($from)->addDays((int) ($filters['span'] ?? 7))->toDateString();
        $days = Stay::nights($from, $to, 366);
        $props += ['property' => $p->only('id', 'name', 'timezone', 'check_out_time'), 'today' => $today, 'from' => $from, 'to' => $to];
        $units = $p->units()->where('tenant_id', $p->tenant_id)->orderBy('name');
        $ids = $units->pluck('id');
        if ($tasks) {
            $team = Membership::where('tenant_id', $p->tenant_id)->where('status', 'active')->whereIn('role', ['maintenance', 'housekeeping'])->whereHas('assignments', fn ($q) => $q->where('property_id', $p->id))->with('user:id,name')->get()->map(fn ($m) => ['id' => $m->id, 'name' => $m->user->name, 'role' => $m->role]);
            $queue = Task::where('tenant_id', $p->tenant_id)->whereIn('unit_id', $ids)->where(fn ($q) => $q->where('status', '!=', 'done')->orWhere('completed_at', '>=', now()->subDay()));
            if (! $a->readsCatalog()) {
                $queue->where('assigned_membership_id', $a->membership->id)->where('kind', $role === 'housekeeping' ? 'turnover' : 'repair');
            }
            $props += ['tasks' => $queue->orderByRaw("status='done',due_at")->get(['id', 'unit_id', 'kind', 'instructions', 'status', 'due_at', 'version', 'assigned_membership_id']), 'team' => $a->editsCatalog() ? $team : [], 'units' => $units->get(['id', 'code'])];
        } elseif ($report) {
            $props['report'] = Report::make($p, $from, $to);
        } elseif ($section === 'calendar') {
            $expired = DB::table('reservations')->where('tenant_id', $p->tenant_id)->where('property_id', $p->id)->where('status', 'held')->where('expires_at', '<=', now())->pluck('unit_id')->unique();
            foreach ($expired as $unitId) {
                Reservations::expire($unitId);
            }
            $props += ['days' => $days, 'units' => $units->get(['id', 'name', 'code', 'active_from', 'active_until', 'safety_hold']), 'slots' => DB::table('allocations as a')->leftJoin('reservations as r', 'r.id', '=', 'a.reservation_id')->where('a.tenant_id', $p->tenant_id)->whereIn('a.unit_id', $ids)->where('a.stay_date', '>=', $from)->where('a.stay_date', '<', $to)->get(['a.unit_id', 'a.stay_date', 'r.id', 'r.code', 'r.status'])];
        } else {
            $props += ['units' => $units->get(['id', 'name', 'code', 'cleaning_status', 'safety_hold']), 'pending' => Task::where('tenant_id', $p->tenant_id)->whereIn('unit_id', $ids)->where('status', '!=', 'done')->orderBy('due_at')->limit(5)->get(['id', 'unit_id', 'kind', 'due_at', 'status']), 'visits' => DB::table('reservations')->where('tenant_id', $p->tenant_id)->where('property_id', $p->id)->where(fn ($q) => $q->where('status', 'checked_in')->orWhere(fn ($q) => $q->where('status', 'confirmed')->where('check_in', '<=', $today))->orWhere(fn ($q) => $q->where('status', 'checked_out')->where('checked_out_at', '>=', Time::parse($today, $p->timezone)->utc())))->orderBy('arrival_at')->get(['id', 'unit_id', 'code', 'check_in', 'check_out', 'status', 'arrival_at', 'late_note'])];
        }

        return $request->wantsJson() ? response()->json($props) : $this->page($request, $a, 'Operations', $props);
    }

    public function visit(Request $request, string $tenant, string $id, string $action)
    {
        $a = $this->access($request, 'view');
        $data = $request->validate(match ($action) {
            'check-in' => ['identity' => 'accepted'],'no-show' => ['absence_verified' => 'accepted', 'note' => 'required|string|max:300'],'late' => ['note' => 'required|string|max:300'],default => []
        });
        Visits::change($a, $id, $action, $data);

        return $request->wantsJson() ? response()->json(['ok' => true]) : back();
    }

    public function repair(Request $request, string $tenant, string $unit)
    {
        $a = $this->access($request);
        abort_if($a->membership->role === 'finance', 403);
        $u = $a->unit($unit);
        $data = $request->validate(['instructions' => 'required|string|max:300']);
        DB::transaction(function () use ($a, $u, $data) {
            $locked = Unit::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $locked->update(['safety_hold' => true]);
            $t = Task::create(['tenant_id' => $u->tenant_id, 'unit_id' => $u->id, 'kind' => 'repair', 'instructions' => $data['instructions'], 'due_at' => now()->addHours(2)]);
            CatalogAudit::record($a, 'repair.reported', $t);
        });

        return $request->wantsJson() ? response()->json(['ok' => true]) : back();
    }

    public function task(Request $request, string $tenant, string $id)
    {
        $a = $this->access($request);
        $data = $request->validate(['version' => 'required|integer', 'action' => 'required|in:assign,start,finish,review', 'member' => 'nullable|uuid|required_if:action,assign']);
        $t = Task::where('tenant_id', $a->tenant->id)->whereIn('unit_id', Unit::whereIn('property_id', $a->properties()->select('id'))->select('id'))->findOrFail($id);
        DB::transaction(function () use ($a, $t, $data) {
            $u = Unit::whereKey($t->unit_id)->lockForUpdate()->firstOrFail();
            $task = Task::whereKey($t->id)->lockForUpdate()->firstOrFail();
            $role = $task->kind === 'repair' ? 'maintenance' : 'housekeeping';
            $manager = $a->editsCatalog();
            abort_unless($manager || ($a->membership->id === $task->assigned_membership_id && $a->membership->role === $role), 403);
            abort_if($data['version'] != $task->version, 409, 'Tugas telah berubah. Muat ulang halaman.');
            $update = ['version' => $task->version + 1];
            $actor = $a->membership->user_id;
            switch ($data['action']) {
                case 'assign':
                    abort_unless($manager, 403);
                    abort_unless(in_array($task->status, ['open', 'in_progress']), 409);
                    $m = Membership::where('tenant_id', $u->tenant_id)->where('status', 'active')->where('role', $role)->whereHas('assignments', fn ($q) => $q->where('property_id', $u->property_id))->findOrFail($data['member']);
                    $update['assigned_membership_id'] = $m->id;
                    break;
                case 'start':
                    abort_unless($task->status === 'open', 409);
                    $update += ['status' => 'in_progress', 'started_at' => now()];
                    if ($role === 'housekeeping') {
                        $u->update(['cleaning_status' => 'cleaning']);
                    }break;
                case 'finish':
                    abort_unless($task->status === 'in_progress', 409);
                    $update += ['status' => $role === 'housekeeping' ? 'done' : 'review', 'completed_by' => $actor, 'completed_at' => now()];
                    if ($role === 'housekeeping') {
                        $u->update(['cleaning_status' => 'ready']);
                    }break;
                case 'review':
                    abort_unless($manager, 403);
                    abort_unless($task->status === 'review', 409);
                    $update += ['status' => 'done', 'reviewed_by' => $actor];
                    if (! Task::where('unit_id', $u->id)->where('kind', 'repair')->where('status', '!=', 'done')->where('id', '!=', $task->id)->exists()) {
                        $u->update(['safety_hold' => false]);
                    }
                    break;
            }
            $task->update($update);
            CatalogAudit::record($a, 'task.'.$data['action'], $task, ['version' => $task->version, 'member' => $task->assigned_membership_id]);
        });

        return $request->wantsJson() ? response()->json(['ok' => true]) : back();
    }
}
