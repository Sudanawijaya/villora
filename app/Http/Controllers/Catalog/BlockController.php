<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Booking\Reservations;
use App\Domain\Booking\Stay;
use App\Domain\Catalog\CatalogAudit;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BlockController extends CatalogController
{
    public function change(Request $request, string $tenant, string $unit, ?string $block = null)
    {
        $a = $this->access($request, 'edit');
        $u = $a->unit($unit);
        Reservations::expire($u->id);
        $data = $request->validate(['reason' => 'required|string|max:300', ...($block ? [] : ['start_date' => 'required|date_format:Y-m-d|after:1900-01-01|before:9999-01-01', 'end_date' => 'required|date_format:Y-m-d|after:start_date|before:9999-01-01'])]);
        $scope = ['tenant_id' => $a->tenant->id, 'unit_id' => $u->id];

        return DB::transaction(function () use ($request, $a, $u, $scope, $data, $block) {
            Unit::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $actor = $request->user()->id;
            if ($block) {
                $changed = DB::table('blocks')->where($scope)->where('id', $block)->whereNull('released_at')->update(['released_by' => $actor, 'released_at' => now(), 'release_reason' => $data['reason']]);
                abort_unless($changed, 404);
                DB::table('allocations')->where($scope)->where('block_id', $block)->delete();
                CatalogAudit::record($a, 'block.released', $u, ['block_id' => $block]);

                return $request->is('api/*') ? response()->noContent() : back();
            }
            $days = Stay::nights($data['start_date'], $data['end_date'], 366);
            if ($days[0] < now($u->property->timezone)->toDateString()) {
                throw ValidationException::withMessages(['start_date' => 'Tanggal mulai sudah lewat.']);
            }
            if (Stay::calendar($u, $data['start_date'], $data['end_date'])->exists()) {
                if ($request->is('api/*')) {
                    return response()->json(['error' => ['code' => 'UNIT_UNAVAILABLE', 'message' => 'Tanggal bentrok.', 'request_id' => Str::uuid()]], 409);
                }
                throw ValidationException::withMessages(['start_date' => 'Sebagian malam sudah terisi.']);
            }
            $id = (string) Str::uuid();
            DB::table('blocks')->insert([...$scope, ...$data, 'id' => $id, 'created_by' => $actor, 'created_at' => now()]);
            DB::table('allocations')->insert(array_map(fn ($day) => [...$scope, 'block_id' => $id, 'stay_date' => $day], $days));
            CatalogAudit::record($a, 'block.created', $u, ['block_id' => $id]);

            return $request->is('api/*') ? response()->json(['id' => $id], 201) : back();
        });
    }
}
