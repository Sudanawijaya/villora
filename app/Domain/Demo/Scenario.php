<?php

namespace App\Domain\Demo;

use App\Domain\Booking\Reservations;
use App\Domain\Booking\Simulator;
use App\Domain\Booking\Stay;
use App\Domain\Catalog\DemoCatalog;
use App\Domain\Identity\TenantAccess;
use App\Domain\Operations\Visits;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Scenario
{
    public const DAYS = [1, 10, 13];

    public static function seed(): void
    {
        Carbon::setTestNow('2027-06-25 06:00:00 UTC');
        $owner = User::create(['name' => 'Ayu Demo', 'email' => 'demo@example.test', 'password' => Str::random(40)]);
        app(DemoCatalog::class)->seed($owner);
        Unit::query()->update(['published_at' => now()]);
        $access = TenantAccess::resolve($owner, 'aruna-demo');
        $garden = Unit::where('code', 'KMB-02')->firstOrFail();
        $scope = ['tenant_id' => $garden->tenant_id, 'unit_id' => $garden->id];
        $block = Str::uuid();
        DB::table('blocks')->insert([...$scope, 'id' => $block, 'start_date' => '2027-06-29', 'end_date' => '2027-06-30', 'reason' => 'Servis AC', 'created_by' => $owner->id, 'created_at' => now()]);
        DB::table('allocations')->insert([...$scope, 'block_id' => $block, 'stay_date' => '2027-06-29']);
        $id = self::book('TRT-01', '2027-06-28', '2027-07-01');
        self::book('KMB-02', '2027-07-01', '2027-07-02');
        Carbon::setTestNow('2027-06-28 06:00:00 UTC');
        Visits::change($access, $id, 'check-in', ['identity' => true]);
        Carbon::setTestNow('2027-07-01 03:00:00 UTC');
        Visits::change($access, $id, 'check-out', []);
        DB::table('tasks')->where('reservation_id', $id)->update(['assigned_membership_id' => DB::table('memberships')->where('role', 'housekeeping')->value('id')]);
    }

    private static function book(string $code, string $from, string $to): string
    {
        $u = Unit::where('code', $code)->firstOrFail();
        $rates = Stay::price($u, Stay::nights($from, $to), 2);
        $q = (object) ['id' => (string) Str::uuid(), 'tenant_id' => $u->tenant_id, 'unit_id' => $u->id, 'property_id' => $u->property_id, 'check_in' => $from, 'check_out' => $to, 'guests_count' => 2, 'nightly_rates' => json_encode($rates), 'total_idr' => array_sum(array_column($rates, 'price_idr')), 'policy_id' => $u->property->policyVersions()->firstOrFail()->id, 'session_hash' => hash('sha256', Str::random()), 'created_at' => now(), 'expires_at' => now()->addMinutes(5)];
        DB::table('quotes')->insert((array) $q);
        $id = Reservations::hold($q, ['guest' => ['name' => 'Dewi Demo', 'email' => 'dewi@example.test'], 'accepted_policy_version' => 1])['id'];
        $r = Reservations::locked($id);
        $payment = Simulator::start($r, 'QRIS');
        $p = DB::table('payments')->where('id', $payment['merchant_ref'])->first();
        Simulator::receive($r, $p, ['event' => (string) Str::uuid(), 'outcome' => 'success', 'amount' => $r->total_idr, 'currency' => 'IDR']);

        return $id;
    }
}
