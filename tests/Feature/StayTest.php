<?php

namespace Tests\Feature;

use App\Domain\Catalog\DemoCatalog;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StayTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Unit $unit;

    private string $search = '/api/v1/sites/aruna-demo/availability?check_in=2027-07-10&check_out=2027-07-13&guests=4';

    private array $input;

    private string $blocks;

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
        $this->blocks = '/api/v1/sites/aruna-demo/units/'.$this->unit->id.'/blocks';
    }

    public function test_search_and_snapshot_with_override_and_no_hold(): void
    {
        $this->getJson($this->search.'&amenities[]=private_pool')->assertOk()->assertJsonCount(1, 'units')->assertJsonPath('units.0.total_idr', 6200000)->assertJsonPath('units.0.nights.1.price_idr', 2200000)->assertJsonCount(3, 'units.0.nights')->assertJsonMissingPath('units.0.tenant_id');
        $this->getJson($this->search.'&budget=6100000')->assertJsonCount(0, 'units');
        $this->getJson($this->search.'&amenities[]=parking')->assertJsonCount(0, 'units');
        $this->getJson(str_replace('guests=4', 'guests=5', $this->search))->assertJsonCount(0, 'units');
        $this->postJson('/api/v1/quotes', $this->input + ['total_idr' => 1])->assertCreated()->assertJsonPath('total_idr', 6200000);
        $q = DB::table('quotes')->first();
        $this->assertSame(300, strtotime($q->expires_at) - strtotime($q->created_at));
        $this->assertSame($this->unit->property->policyVersions()->first()->id, $q->policy_id);
        $this->assertDatabaseCount('allocations', 0);
    }

    public function test_public_media_and_detail_obey_tenant_publication_and_safety(): void
    {
        $path = '/stay/aruna-demo/units/'.$this->unit->id;
        $photo = $path.'/photos/'.$this->unit->media()->first()->id;
        $this->get($photo)->assertOk();
        $this->get(str_replace('aruna-demo', 'sagara-demo', $photo))->assertNotFound();
        $this->get($path)->assertInertia(fn (Assert $p) => $p->component('Villa')->missing('villa.photos.0.object_key'));
        $this->postJson('/api/v1/quotes', [...$this->input, 'slug' => 'sagara-demo'])->assertNotFound();
        $this->unit->update(['safety_hold' => true]);
        $this->get($path)->assertNotFound();
        $this->unit->update(['safety_hold' => false, 'published_at' => null]);
        $this->get($photo)->assertNotFound();
        $this->getJson($this->search)->assertJsonCount(0, 'units');
    }

    public function test_block_conflict_checkout_boundary_and_release(): void
    {
        $block = ['start_date' => '2027-07-13', 'end_date' => '2027-07-15', 'reason' => 'Perbaikan AC'];
        $this->actingAs($this->owner);
        $id = $this->postJson($this->blocks, $block)->assertCreated()->json('id');
        $this->assertDatabaseCount('allocations', 2);
        $this->getJson($this->search)->assertJsonCount(1, 'units');
        $this->postJson($this->blocks, [...$block, 'start_date' => '2027-07-12'])->assertConflict();
        $this->assertDatabaseCount('blocks', 1);
        $this->postJson('/api/v1/quotes', [...$this->input, 'check_out' => '2027-07-14'])->assertConflict();
        $this->getJson(str_replace('07-13', '07-14', $this->search))->assertJsonCount(0, 'units');
        $this->deleteJson($this->blocks.'/'.$id, ['reason' => 'Selesai'])->assertNoContent();
        $this->assertDatabaseCount('allocations', 0);
        $this->assertDatabaseHas('blocks', ['id' => $id, 'released_by' => $this->owner->id]);
        $this->postJson('/api/v1/quotes', [...$this->input, 'check_out' => '2027-07-14'])->assertCreated();
    }

    public function test_staff_scope_is_enforced(): void
    {
        $this->postJson($this->blocks, [])->assertUnauthorized();
        $this->actingAs(User::where('email', 'reception@example.test')->firstOrFail())->postJson($this->blocks, [])->assertForbidden();
        $this->actingAs(User::where('email', 'owner.sagara@example.test')->firstOrFail())->postJson($this->blocks, [])->assertNotFound();
        $this->assertDatabaseCount('blocks', 0);
    }

    public function test_validation_local_midnight_and_active_period(): void
    {
        foreach (['2027-07-10', '2027-08-10', 'bad'] as $date) {
            $this->postJson('/api/v1/quotes', [...$this->input, 'check_out' => $date])->assertUnprocessable();
        }
        $this->unit->update(['active_until' => '2027-07-12']);
        $this->getJson($this->search)->assertJsonCount(1, 'units');
        $this->getJson(str_replace('07-13', '07-14', $this->search))->assertJsonCount(0, 'units');
        $this->travelTo(Carbon::parse('2027-07-10 16:01:00 UTC'));
        $this->getJson($this->search)->assertUnprocessable();
    }
}
