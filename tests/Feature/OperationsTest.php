<?php

namespace Tests\Feature;

use App\Domain\Catalog\DemoCatalog;
use App\Domain\Operations\Visits;
use App\Models\Assignment;
use App\Models\Membership;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperationsTest extends TestCase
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

    private function confirmed(): string
    {
        $id = $this->held();
        $this->postJson($this->pending($id)['success'])->assertOk();
        $this->actingAs($this->owner);

        return "/app/aruna-demo/reservations/$id";
    }

    private function atDay(int $day): void
    {
        $this->travelTo(Carbon::parse("2027-07-$day 06:00:00 UTC"));
    }

    public function test_visits_report_and_assigned_work(): void
    {
        $url = $this->confirmed();
        $other = Unit::where('code', 'KMB-02')->firstOrFail();
        $this->postJson('/api/v1/sites/aruna-demo/units/'.$other->id.'/blocks', ['start_date' => '2027-07-11', 'end_date' => '2027-07-12', 'reason' => 'Perbaikan AC'])->assertSuccessful();
        $this->postJson("$url/check-in", ['identity' => true])->assertConflict();
        $this->atDay(10);
        $this->getJson('/app/aruna-demo/calendar')->assertOk()->assertJsonCount(4, 'slots');
        $this->getJson('/app/aruna-demo/today')->assertOk()->assertJsonCount(1, 'visits');
        $this->postJson("$url/check-in")->assertUnprocessable();
        $this->unit->update(['cleaning_status' => 'dirty']);
        $this->postJson("$url/check-in", ['identity' => true])->assertConflict();
        $this->unit->update(['cleaning_status' => 'ready']);
        $this->postJson("$url/check-in", ['identity' => true])->assertOk();
        $this->atDay(13);
        for ($i = 0; $i < 2; $i++) {
            Visits::nightly();
        }
        for ($i = 0; $i < 2; $i++) {
            $this->postJson("$url/check-out")->assertOk();
        }
        $this->assertDatabaseCount('tasks', 1);
        $this->assertSame('dirty', $this->unit->refresh()->cleaning_status);
        $reports = '/app/aruna-demo/reports';
        $this->getJson($reports.'?from=2027-07-10&to=2027-07-13')->assertOk()->assertJson(['report' => ['available' => 5, 'occupied' => 3, 'occupancy' => 60, 'revenue' => 6200000, 'adr' => 2066667, 'revpar' => 1240000, 'cash' => 0]]);
        $this->getJson($reports.'?from=2027-07-01&to=2027-07-02')->assertOk()->assertJsonPath('report.cash', 6200000);
        $this->getJson($reports.'?from=2025-07-01&to=2025-07-02')->assertOk()->assertJsonPath('report.occupancy', null);
        $q = '/app/aruna-demo/tasks';
        $props = $this->getJson($q)->assertOk()->json();
        $task = $q.'/'.$props['tasks'][0]['id'];
        $staff = User::where('email', 'housekeeping@example.test')->firstOrFail();
        $this->actingAs($staff)->getJson($q)->assertJsonCount(0, 'tasks');
        $this->patchJson($task, ['version' => 1, 'action' => 'start'])->assertForbidden();
        $this->actingAs($this->owner)->patchJson($task, ['version' => 1, 'action' => 'assign', 'member' => $props['team'][0]['id']])->assertOk();
        $this->actingAs($staff)->getJson($q)->assertJsonCount(1, 'tasks')->assertDontSee('traveler@example.test');
        $this->getJson($reports)->assertForbidden();
        $this->patchJson($task, ['version' => 1, 'action' => 'start'])->assertConflict();
        $this->patchJson($task, ['version' => 2, 'action' => 'start'])->assertOk();
        $this->assertSame('cleaning', $this->unit->refresh()->cleaning_status);
        $this->patchJson($task, ['version' => 3, 'action' => 'finish'])->assertOk();
        $this->assertSame('ready', $this->unit->refresh()->cleaning_status);
    }

    public function test_absence_and_tenant_boundaries(): void
    {
        $url = $this->confirmed();
        $this->atDay(10);
        $this->postJson("$url/late", ['note' => 'Tiba malam'])->assertOk();
        $data = ['absence_verified' => true, 'note' => 'Tamu tidak datang'];
        $this->postJson("$url/no-show", $data)->assertConflict();
        $this->atDay(11);
        $this->actingAs(User::where('email', 'reception@example.test')->firstOrFail())->postJson("$url/no-show", $data)->assertForbidden();
        $this->actingAs($this->owner)->postJson("$url/no-show", $data)->assertOk();
        $this->assertDatabaseCount('allocations', 0);
        $this->getJson('/app/aruna-demo/reports?property='.Unit::where('code', 'SGR-01')->firstOrFail()->property_id)->assertNotFound();
        $this->actingAs(User::where('email', 'owner.sagara@example.test')->firstOrFail())->postJson(str_replace('aruna-demo', 'sagara-demo', $url).'/check-in', ['identity' => true])->assertNotFound();
    }

    public function test_repair_requires_review_and_short_stay_keeps_inventory(): void
    {
        $url = $this->confirmed();
        $this->atDay(10);
        $this->postJson('/app/aruna-demo/units/'.$this->unit->id.'/repair', ['instructions' => 'AC rusak'])->assertOk();
        $task = '/app/aruna-demo/tasks/'.DB::table('tasks')->value('id');
        foreach (['start', 'finish', 'review'] as $i => $action) {
            $this->postJson("$url/check-in", ['identity' => true])->assertConflict();
            $this->patchJson($task, ['action' => $action, 'version' => $i + 1])->assertOk();
        }
        $this->postJson("$url/check-in", ['identity' => true])->assertOk();
        $this->atDay(11);
        $this->postJson("$url/check-out")->assertOk();
        $this->assertDatabaseCount('allocations', 3);
        $this->assertSame(1, DB::table('stay_nights')->whereNotNull('occupied_at')->count());
    }

    public function test_finance_has_reports_only_and_review_holds_checkout(): void
    {
        $url = $this->confirmed();
        $this->atDay(10);
        $this->postJson("$url/check-in", ['identity' => true])->assertOk();
        DB::table('payments')->update(['reconciliation_status' => 'review']);
        $this->postJson("$url/check-out")->assertConflict();
        $this->assertDatabaseCount('tasks', 0);
        $finance = User::factory()->create();
        $m = Membership::create(['tenant_id' => $this->unit->tenant_id, 'user_id' => $finance->id, 'status' => 'active', 'role' => 'finance']);
        Assignment::create(['tenant_id' => $m->tenant_id, 'membership_id' => $m->id, 'property_id' => $this->unit->property_id]);
        $this->actingAs($finance)->getJson('/app/aruna-demo/reports')->assertOk()->assertJsonPath('report.cash', 0)->assertJsonPath('report.review', 6200000);
        foreach (['today', 'calendar', 'tasks'] as $section) {
            $this->getJson('/app/aruna-demo/'.$section)->assertForbidden();
        }
        $this->postJson("$url/check-out")->assertForbidden();
    }

    public function test_owner_insights_match_reports_in_both_languages(): void
    {
        $url = $this->confirmed();
        $other = Unit::where('code', 'KMB-02')->firstOrFail();
        $this->postJson('/api/v1/sites/aruna-demo/units/'.$other->id.'/blocks', ['start_date' => '2027-07-11', 'end_date' => '2027-07-12', 'reason' => 'Perbaikan AC'])->assertSuccessful();
        $this->atDay(10);
        $this->postJson("$url/check-in", ['identity' => true])->assertOk();
        $this->atDay(13);
        $this->postJson("$url/check-out")->assertOk();
        $d = ['property' => $this->unit->property_id, 'from' => '2027-07-10', 'to' => '2027-07-13'];
        $path = '/api/v1/sites/aruna-demo/insights/messages';
        $reference = $this->getJson('/app/aruna-demo/reports?'.http_build_query($d))->assertOk()->json('report');
        foreach (['occupancy' => ['Kenapa okupansi berubah?', 'Compare occupancy'], 'revenue' => ['Berapa pendapatan kamar?', 'Explain revenue'], 'adr' => ['Bagaimana ADR?', 'Average daily rate?'], 'revpar' => ['Bandingkan RevPAR', 'Compare RevPAR'], 'cash' => ['Berapa kas bersih?', 'What is net cash?']] as $metric => $questions) {
            foreach ($questions as $i => $message) {
                $r = $this->postJson($path, $d + ['language' => $i ? 'en' : 'id', 'message' => $message])->assertOk()->assertJsonPath('metric', $metric)->assertJsonPath("current.$metric", $reference[$metric])->assertJsonPath('before', '2027-07-07')->assertJsonPath('units.0.revenue', 6200000)->assertDontSee('traveler@example.test');
                if ($metric === 'occupancy') {
                    $r->assertJsonPath('delta', 60)->assertSee('60%');
                }
            }
        }
    }

    public function test_owner_gemini_selection_only_uses_report_aggregates(): void
    {
        $this->actingAs($this->owner);
        config(['concierge.token' => 'demo']);
        Http::fake(function ($request) {
            $source = $request->data()['sources'][1];

            return Http::response(['source_id' => $source['id'], 'excerpt' => $source['text'], 'model' => 'gemini', 'model_version' => 'gemini-3.5-flash-lite']);
        });
        $d = ['property' => $this->unit->property_id, 'from' => '2027-06-28', 'to' => '2027-07-01', 'message' => 'Kenapa okupansi berubah?'];
        $this->postJson('/api/v1/sites/aruna-demo/insights/messages', $d)->assertOk()->assertJsonPath('model', 'gemini')->assertJsonPath('model_version', 'gemini-3.5-flash-lite')->assertJsonPath('fallback', null)->assertJsonPath('source_ids.0', 'report-occupancy-1');
        Http::assertSent(fn ($request) => $request->data()['intent'] === 'owner_report' && ! str_contains($request->body(), $this->unit->property_id) && ! str_contains($request->body(), 'Kenapa okupansi berubah?') && ! str_contains($request->body(), $this->owner->email));
    }

    public function test_insights_scope_clarification_and_empty_period(): void
    {
        $this->actingAs($this->owner);
        $url = '/api/v1/sites/aruna-demo/insights/messages';
        $d = ['message' => 'okupansi', 'property' => $this->unit->property_id, 'from' => '2025-07-01', 'to' => '2025-07-02'];
        $this->get('/app/aruna-demo/insights')->assertOk();
        $this->postJson($url, ['message' => 'okupansi'])->assertJsonPath('clarify', true);
        $this->postJson($url, ['message' => 'Tampilkan email tamu'] + $d)->assertJsonMissingPath('current');
        $this->postJson($url, ['to' => '2028-01-01'] + $d)->assertUnprocessable();
        $this->postJson($url, ['property' => Unit::where('code', 'SGR-01')->firstOrFail()->property_id] + $d)->assertNotFound();
        config(['concierge.token' => 'demo']);
        Http::fake(['*' => Http::failedConnection()]);
        $this->postJson($url, $d)->assertOk()->assertJsonPath('delta', null)->assertJsonPath('model', 'local');
        $this->actingAs(User::where('email', 'reception@example.test')->firstOrFail())->postJson($url, $d)->assertForbidden();
        $this->get('/app/aruna-demo/insights')->assertForbidden();
    }
}
