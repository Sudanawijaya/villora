<?php

namespace Tests\Feature;

use App\Domain\Catalog\DemoCatalog;
use App\Models\Amenity;
use App\Models\Assignment;
use App\Models\Membership;
use App\Models\Property;
use App\Models\Rate;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'pgsql'
            || DB::selectOne('select current_database() as db')->db !== 'villora_test') {
            throw new \RuntimeException('Gunakan PostgreSQL villora_test khusus pengujian.');
        }
    }

    private User $owner;

    private Tenant $aruna;

    private Tenant $sagara;

    private Property $ubud;

    private Property $sanur;

    private Unit $teratai;

    private Unit $ocean;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->owner = User::factory()->create(['email' => 'demo@example.test']);
        app(DemoCatalog::class)->seed($this->owner);
        $this->aruna = Tenant::where('slug', 'aruna-demo')->firstOrFail();
        $this->sagara = Tenant::where('slug', 'sagara-demo')->firstOrFail();
        $this->ubud = $this->aruna->properties()->firstOrFail();
        $this->sanur = $this->sagara->properties()->firstOrFail();
        $this->teratai = $this->ubud->units()->where('code', 'TRT-01')->firstOrFail();
        $this->ocean = $this->sanur->units()->firstOrFail();
    }

    private function unitUrl(?Unit $unit = null, string $business = 'aruna-demo'): string
    {
        return '/app/'.$business.'/units/'.($unit ?? $this->teratai)->id;
    }

    private function propertyData(string $slug = 'new-villa'): array
    {
        return ['name' => 'Villa Baru', 'slug' => $slug, 'address' => 'Bali', 'timezone' => 'Asia/Makassar', 'check_in_time' => '14:00', 'check_out_time' => '11:00'];
    }

    private function unitData(array $overrides = []): array
    {
        return [...['code' => 'NEW-01', 'name' => 'Unit baru', 'description' => null, 'max_guests' => 4, 'base_rate_idr' => 1500000, 'active_from' => '2027-01-01', 'active_until' => null, 'amenity_ids' => [Amenity::firstOrFail()->id]], ...$overrides];
    }

    public function test_owner_publishes_teratai_and_other_business_cannot_read_or_change_it(): void
    {
        $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->has('businesses', 1)->where('businesses.0.slug', 'aruna-demo'));
        $this->get('/app/aruna-demo')->assertInertia(fn (Assert $p) => $p->where('counts.units', 2));
        $this->post($this->unitUrl().'/publication', ['published' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($this->teratai->fresh()->published_at);
        $this->get($this->unitUrl($this->ocean))->assertNotFound();
        $this->get('/app/sagara-demo')->assertNotFound();
        $sagaraOwner = User::where('email', 'owner.sagara@example.test')->firstOrFail();
        $this->actingAs($sagaraOwner)->get('/app/sagara-demo')->assertOk();
        $this->patch($this->unitUrl($this->teratai, 'sagara-demo'), $this->unitData())->assertNotFound();
        $this->post($this->unitUrl().'/publication', ['published' => false])->assertNotFound();
        $this->assertNotNull($this->teratai->fresh()->published_at);
    }

    public function test_owner_can_create_catalog_and_policy_revisions_and_update_rates(): void
    {
        $this->actingAs($this->owner)->post('/app/aruna-demo/properties', $this->propertyData())->assertRedirect()->assertSessionHasNoErrors();
        $property = $this->aruna->properties()->where('slug', 'new-villa')->firstOrFail();
        $url = '/app/aruna-demo/properties/'.$property->id;
        $this->post($url.'/units', $this->unitData())->assertRedirect()->assertSessionHasNoErrors();
        $unit = $property->units()->firstOrFail();
        $unitUrl = $this->unitUrl($unit);
        $this->assertCount(1, $unit->amenities);
        $this->post($unitUrl.'/publication', ['published' => true])->assertSessionHasErrors('published');
        $this->post($url.'/publication', ['published' => true])->assertSessionHasErrors('published');
        foreach (['Aturan awal', 'Aturan baru'] as $rules) {
            $this->post($url.'/policy', ['cancellation_terms' => 'Refund simulasi', 'house_rules' => $rules])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseHas('policies', ['property_id' => $property->id, 'version' => 1, 'house_rules' => 'Aturan awal']);
        $this->assertDatabaseHas('policies', ['property_id' => $property->id, 'version' => 2, 'house_rules' => 'Aturan baru']);
        $this->post($url.'/publication', ['published' => true])->assertSessionHasNoErrors();
        $this->post($unitUrl.'/publication', ['published' => true])->assertSessionHasNoErrors();
        $this->patch($unitUrl, $this->unitData(['amenity_ids' => [], 'name' => 'Diperbarui']))->assertSessionHasNoErrors();
        $this->assertCount(0, $unit->fresh()->amenities);
        foreach ([2200000, 2300000] as $amount) {
            $this->post($unitUrl.'/rates', ['stay_date' => '2027-07-11', 'amount_idr' => $amount])->assertSessionHasNoErrors();
        }
        $this->assertCount(1, $unit->rates);
        $this->assertDatabaseHas('rates', ['unit_id' => $unit->id, 'amount_idr' => 2300000]);
        $this->delete($unitUrl.'/rates/'.$unit->rates->first()->id)->assertRedirect();
        $this->assertCount(0, $unit->fresh()->rates);
        $this->assertDatabaseHas('audit_events', ['tenant_id' => $this->aruna->id, 'action' => 'unit.created', 'entity_id' => $unit->id]);
    }

    public function test_manager_assignment_and_receptionist_read_only_and_inactive_membership(): void
    {
        $manager = User::factory()->create();
        $membership = $this->aruna->memberships()->create(['user_id' => $manager->id, 'role' => 'manager', 'status' => 'active']);
        $this->actingAs($manager)->get($this->unitUrl())->assertNotFound();
        Assignment::create(['tenant_id' => $this->aruna->id, 'membership_id' => $membership->id, 'property_id' => $this->ubud->id]);
        $this->get($this->unitUrl())->assertOk();
        $this->patch($this->unitUrl(), $this->unitData(['code' => 'TRT-01']))->assertSessionHasNoErrors();
        $this->post('/app/aruna-demo/properties', $this->propertyData())->assertForbidden();
        $this->get('/app/aruna-demo/team')->assertForbidden();
        $receptionist = User::where('email', 'reception@example.test')->firstOrFail();
        $this->actingAs($receptionist)->get($this->unitUrl())->assertOk();
        $this->patch($this->unitUrl(), $this->unitData())->assertForbidden();
        $membership->update(['status' => 'inactive']);
        $this->actingAs($manager)->get('/app/aruna-demo')->assertNotFound();
        $housekeeping = User::where('email', 'housekeeping@example.test')->firstOrFail();
        $this->actingAs($housekeeping)->get('/app/aruna-demo')->assertInertia(fn (Assert $p) => $p->where('counts', null)->has('properties', 0));
        $this->get($this->unitUrl())->assertForbidden();
    }

    public function test_team_owner_cannot_assign_foreign_property_or_edit_owner(): void
    {
        $staff = User::factory()->create();
        $url = '/app/aruna-demo/team';
        $data = ['email' => $staff->email, 'role' => 'manager', 'status' => 'active', 'property_ids' => [$this->sanur->id]];
        $this->actingAs($this->owner)->post($url, $data)->assertSessionHasErrors('property_ids.0');
        $data['property_ids'] = [$this->ubud->id];
        $this->post($url, $data)->assertSessionHasNoErrors();
        $member = Membership::where('user_id', $staff->id)->firstOrFail();
        $this->assertDatabaseHas('assignments', ['membership_id' => $member->id, 'property_id' => $this->ubud->id]);
        $this->patch($url.'/'.$member->id, [...$data, 'status' => 'inactive', 'property_ids' => []])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('assignments', ['membership_id' => $member->id]);
        $ownerMember = $this->aruna->memberships()->where('role', 'owner')->firstOrFail();
        $this->patch($url.'/'.$ownerMember->id, $data)->assertForbidden();
    }

    public function test_media_is_private_and_cross_tenant_requests_fail(): void
    {
        $this->actingAs($this->owner);
        $url = $this->unitUrl().'/media';
        $photo = new UploadedFile(public_path('images/villa.webp'), 'villa.webp', 'image/webp', null, true);
        $this->post($url, ['photo' => $photo, 'alt' => 'Villa'])->assertSessionHasNoErrors();
        $m = $this->teratai->media()->where('alt', 'Villa')->firstOrFail();
        Storage::disk('local')->assertExists($m->object_key);
        $this->get($url.'/'.$m->id)->assertOk()->assertHeader('content-type', 'image/webp')->assertHeader('x-content-type-options', 'nosniff');
        $other = $this->ocean->media()->firstOrFail();
        $this->get($url.'/'.$other->id)->assertNotFound();
        $this->delete($url.'/'.$other->id)->assertNotFound();
        $this->delete($url.'/'.$m->id)->assertRedirect();
        Storage::disk('local')->assertMissing($m->object_key);
    }

    public function test_composite_foreign_key_rejects_cross_tenant_rate(): void
    {
        try {
            DB::transaction(fn () => Rate::create(['tenant_id' => $this->aruna->id, 'unit_id' => $this->ocean->id, 'stay_date' => '2027-07-12', 'amount_idr' => 2000000]));
            $this->fail('Cross-tenant rate should fail.');
        } catch (QueryException $e) {
            $this->assertSame('23503', $e->getCode());
        }
    }

    public function test_demo_seed_preserves_existing_accounts_and_edits(): void
    {
        $hash = $this->owner->password;
        $this->teratai->update(['name' => 'Nama baru']);
        $this->assertSame([], app(DemoCatalog::class)->seed($this->owner));
        $this->assertSame($hash, $this->owner->fresh()->password);
        $this->assertSame('Nama baru', $this->teratai->fresh()->name);
        $this->assertDatabaseCount('tenants', 2);
        $this->assertDatabaseCount('units', 3);
    }
}
