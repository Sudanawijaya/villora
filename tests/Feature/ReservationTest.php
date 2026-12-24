<?php

namespace Tests\Feature;

use App\Domain\Booking\Reservations;
use App\Domain\Booking\Simulator;
use App\Domain\Catalog\DemoCatalog;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReservationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Unit $unit;

    private array $input;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'pgsql' || DB::selectOne('select current_database() as db')->db !== 'villora_test') {
            throw new \RuntimeException('Gunakan villora_test.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo(now()->setDate(2027, 7, 1)->startOfDay());
        $this->owner = User::factory()->create();
        app(DemoCatalog::class)->seed($this->owner);
        $this->unit = Unit::where('code', 'TRT-01')->firstOrFail();
        $this->unit->update(['published_at' => now()]);
        $this->input = ['slug' => 'aruna-demo', 'unit_id' => $this->unit->id, 'check_in' => '2027-07-10', 'check_out' => '2027-07-13', 'guests' => 4];
    }

    private function offer(): array
    {
        $this->withCredentials();
        $id = $this->postJson('/api/v1/quotes', $this->input)->assertCreated()->json('quote_id');
        $this->withCookie(config('session.cookie'), session()->getId());

        return ['quote_id' => $id, 'guest' => ['name' => 'Ayu Demo', 'email' => 'traveler@example.test'], 'consent' => true, 'accepted_policy_version' => 1];
    }

    private function submit(string $path, array $data, string $key = 'example-request')
    {
        return $this->postJson('/api/v1/reservations'.$path, $data, ['Idempotency-Key' => $key]);
    }

    private function held(): string
    {
        return $this->submit('', $this->offer())->assertCreated()->json('id');
    }

    private function pending(string $id): array
    {
        $this->submit("/$id/payments", ['method' => 'QRIS'])->assertCreated();

        return $this->getJson('/api/v1/reservations/'.$id)->assertOk()->json('simulation');
    }

    public function test_replay_and_payload_conflict(): void
    {
        $data = $this->offer();
        $id = $this->submit('', $data)->assertCreated()->json('id');
        $this->submit('', $data)->assertCreated()->assertJsonPath('id', $id);
        $data['guest']['name'] = 'Lain';
        $this->submit('', $data)->assertConflict();
        $this->submit('', $data, 'different-key')->assertConflict();
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('stay_nights', 3);
        $this->assertDatabaseCount('allocations', 3);
    }

    public function test_repricing_and_expired_quote(): void
    {
        $data = $this->offer();
        $this->unit->update(['base_rate_idr' => 2100000]);
        $this->submit('', $data)->assertConflict()->assertJsonPath('new_total', 6400000);
        $this->travel(5)->minutes();
        $this->submit('', $data, 'other-key')->assertGone();
        $this->assertDatabaseCount('guests', 0);
    }

    public function test_payment_duplicate_failure_and_refund_boundary(): void
    {
        $id = $this->held();
        $actions = $this->pending($id);
        $this->submit("/$id/payments", ['method' => 'QRIS'])->assertCreated();
        $this->submit("/$id/payments", ['method' => 'QRIS'], 'other-key')->assertConflict();
        $this->postJson($actions['success'].'x')->assertForbidden();
        $this->postJson($actions['success'])->assertOk()->assertJsonPath('disposition', 'confirmed');
        $this->postJson($actions['success'])->assertOk();
        $this->assertDatabaseCount('payment_events', 1);
        $this->postJson($actions['failed'])->assertJsonPath('disposition', 'ignored');
        $this->assertDatabaseHas('payments', ['status' => 'success']);
        $this->travelTo(Carbon::parse('2027-07-08 06:00:00 UTC'));
        $data = ['reason' => 'Perubahan jadwal', 'confirm' => true, 'expected_refund' => 6200000];
        $this->submit("/$id/cancel", $data)->assertOk()->assertJsonPath('refund_idr', 6200000);
        $this->submit("/$id/cancel", $data)->assertOk();
        $this->assertDatabaseCount('refunds', 1);
        $this->assertDatabaseCount('allocations', 0);
        $url = "/app/aruna-demo/reservations/$id/refund";
        $this->actingAs(User::where('email', 'reception@example.test')->firstOrFail())->postJson($url, ['action' => 'approve'])->assertForbidden();
        $this->actingAs($this->owner)->postJson($url, ['action' => 'approve'], ['Idempotency-Key' => 'approve-123'])->assertOk();
        $this->postJson($url, ['action' => 'settle'], ['Idempotency-Key' => 'settle-123'])->assertOk();
        $this->assertDatabaseHas('refunds', ['status' => 'settled']);
    }

    public function test_no_refund_one_second_inside_cutoff(): void
    {
        $id = $this->held();
        $actions = $this->pending($id);
        $this->postJson($actions['success'])->assertOk();
        $this->travelTo(Carbon::parse('2027-07-08 06:00:01 UTC'));
        $this->submit("/$id/cancel", ['reason' => 'Uji', 'confirm' => true, 'expected_refund' => 0])->assertOk();
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_expired_hold_does_not_reclaim_new_booking(): void
    {
        $id = $this->held();
        $actions = $this->pending($id);
        $this->travel(15)->minutes();
        Reservations::expire();
        $this->assertDatabaseCount('allocations', 0);
        $second = $this->submit('', $this->offer(), 'second-hold')->assertCreated()->json('id');
        $this->postJson($actions['success'])->assertJsonPath('disposition', 'review');
        $this->assertDatabaseHas('reservations', ['id' => $id, 'status' => 'expired']);
        $this->assertDatabaseHas('payments', ['reconciliation_status' => 'review']);
        $this->assertDatabaseHas('allocations', ['reservation_id' => $second]);
        $this->assertDatabaseCount('allocations', 3);
    }

    public function test_cross_session_access_and_scoped_staff(): void
    {
        $id = $this->held();
        DB::table('reservations')->where('id', $id)->update(['session_hash' => str_repeat('0', 64)]);
        $this->getJson('/api/v1/reservations/'.$id)->assertNotFound();
        $this->actingAs(User::where('email', 'owner.sagara@example.test')->firstOrFail())->get('/app/sagara-demo/reservations/'.$id)->assertNotFound();
        $this->actingAs($this->owner)->get('/app/aruna-demo/reservations/'.$id)->assertInertia(fn (Assert $p) => $p->component('Booking')->where('record.id', $id)->missing('record.session_hash'));
        $this->get('/app/aruna-demo/reservations?status=held')->assertInertia(fn (Assert $p) => $p->has('orders', 1));
    }

    public function test_mismatch_and_review_are_separate_from_confirmation(): void
    {
        $id = $this->held();
        $this->pending($id);
        $p = DB::table('payments')->first();
        $event = ['amount' => 1, 'currency' => 'IDR', 'outcome' => 'success', 'event' => (string) Str::uuid()];
        DB::transaction(fn () => Simulator::receive(Reservations::locked($id), $p, $event));
        $this->assertDatabaseHas('payments', ['status' => 'pending', 'reconciliation_status' => 'review']);
        $this->actingAs($this->owner)->postJson("/app/aruna-demo/reservations/$id/reconcile", ['payment' => $p->id, 'resolution' => 'verified'], ['Idempotency-Key' => 'reconcile-demo'])->assertOk();
        $this->assertDatabaseHas('reservations', ['id' => $id, 'status' => 'held']);
    }

    public function test_single_use_email_token_and_outbox(): void
    {
        $id = $this->held();
        $this->artisan('villora:tick')->assertSuccessful();
        $this->artisan('villora:tick')->assertSuccessful();
        $this->assertDatabaseCount('guest_links', 1);
        $hash = hash('sha256', str_repeat('a', 64));
        DB::table('guest_links')->update(['token_hash' => $hash]);
        $this->post('/guest-access', ['token' => str_repeat('a', 64)])->assertRedirect('/booking/'.$id);
        $this->post('/guest-access', ['token' => str_repeat('a', 64)])->assertNotFound();
    }
}
