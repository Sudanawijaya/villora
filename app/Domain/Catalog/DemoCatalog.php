<?php

namespace App\Domain\Catalog;

use App\Models\Amenity;
use App\Models\Assignment;
use App\Models\Media;
use App\Models\Membership;
use App\Models\PolicyVersion;
use App\Models\Property;
use App\Models\Rate;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DemoCatalog
{
    public function seed(User $owner): array
    {
        return DB::transaction(function () use ($owner) {
            $created = [];
            $accounts = [];
            foreach ([
                'owner.sagara@example.test' => 'Made Demo',
                'reception@example.test' => 'Putu Demo',
                'housekeeping@example.test' => 'Wayan Demo',
            ] as $email => $name) {
                $user = User::where('email', $email)->first();
                if (! $user) {
                    $password = Str::random(22);
                    $user = User::create(['email' => $email, 'name' => $name, 'password' => $password]);
                    $created[$email] = $password;
                }
                $accounts[$email] = $user;
            }

            $aruna = $this->tenant('aruna-demo', 'Aruna Hospitality', $owner);
            $sagara = $this->tenant('sagara-demo', 'Sagara Retreats', $accounts['owner.sagara@example.test']);
            $ubud = $this->property($aruna, 'taman-ubud', 'Taman Ubud', 'Ubud, Gianyar · Data simulasi');
            $sanur = $this->property($sagara, 'pesisir-sanur', 'Pesisir Sanur', 'Sanur, Denpasar · Data simulasi');

            $teratai = $this->unit($ubud, 'TRT-01', 'Teratai Pool Villa', 2000000, ['private_pool', 'wifi', 'ac', 'kitchen']);
            $this->unit($ubud, 'KMB-02', 'Kamboja Garden Villa', 1800000, ['wifi', 'ac', 'garden']);
            $this->unit($sanur, 'SGR-01', 'Sagara Ocean Villa', 2400000, ['private_pool', 'wifi', 'parking']);
            if ($teratai->wasRecentlyCreated) {
                Rate::create(['tenant_id' => $aruna->id, 'unit_id' => $teratai->id, 'stay_date' => '2027-07-11', 'amount_idr' => 2200000]);
            }

            foreach (['receptionist' => 'reception@example.test', 'housekeeping' => 'housekeeping@example.test'] as $role => $email) {
                $m = Membership::firstOrCreate(['tenant_id' => $aruna->id, 'user_id' => $accounts[$email]->id], ['role' => $role, 'status' => 'active']);
                if ($m->wasRecentlyCreated) {
                    Assignment::create(['tenant_id' => $aruna->id, 'membership_id' => $m->id, 'property_id' => $ubud->id]);
                }
            }

            return $created;
        });
    }

    private function tenant(string $slug, string $name, User $owner): Tenant
    {
        $tenant = Tenant::where('slug', $slug)->first();
        if ($tenant) {
            if (! $tenant->memberships()->where('user_id', $owner->id)->where('role', 'owner')->exists()) {
                throw new \RuntimeException('Slug demo sudah digunakan oleh bisnis lain.');
            }

            return $tenant;
        }
        $tenant = Tenant::create(['slug' => $slug, 'name' => $name, 'status' => 'active', 'currency' => 'IDR']);
        $tenant->memberships()->create(['user_id' => $owner->id, 'role' => 'owner', 'status' => 'active']);

        return $tenant;
    }

    private function property(Tenant $tenant, string $slug, string $name, string $address): Property
    {
        $p = Property::firstOrCreate(['tenant_id' => $tenant->id, 'slug' => $slug], [
            'name' => $name, 'address' => $address, 'timezone' => 'Asia/Makassar',
            'check_in_time' => '14:00', 'check_out_time' => '11:00', 'publication_status' => 'published',
        ]);
        if ($p->wasRecentlyCreated) {
            PolicyVersion::create(['tenant_id' => $tenant->id, 'property_id' => $p->id, 'version' => 1, 'effective_at' => now(),
                'cancellation_terms' => 'Refund penuh sampai 48 jam sebelum check-in. Setelah itu refund nol (simulasi).',
                'house_rules' => 'Check-in 14.00, check-out 11.00. Dilarang merokok di dalam unit.']);
        }

        return $p;
    }

    private function unit(Property $p, string $code, string $name, int $rate, array $amenities): Unit
    {
        $u = Unit::firstOrCreate(['tenant_id' => $p->tenant_id, 'property_id' => $p->id, 'code' => $code], [
            'name' => $name, 'description' => 'Unit contoh untuk demonstrasi Villa Management.', 'max_guests' => 4,
            'base_rate_idr' => $rate, 'cleaning_status' => 'ready', 'active_from' => '2026-01-01', 'safety_hold' => false,
        ]);
        if ($u->wasRecentlyCreated) {
            $u->amenities()->syncWithPivotValues(Amenity::whereIn('code', $amenities)->pluck('id')->all(), ['tenant_id' => $p->tenant_id]);
            $key = 'catalog/'.$p->tenant_id.'/'.$u->id.'/illustration.webp';
            if (! Storage::disk('local')->put($key, file_get_contents(public_path('images/villa.webp')))) {
                throw new \RuntimeException('Foto demo gagal disimpan.');
            }
            Media::create(['tenant_id' => $p->tenant_id, 'unit_id' => $u->id, 'object_key' => $key, 'alt' => 'Foto ilustrasi vila dan kolam', 'mime_type' => 'image/webp', 'sort_order' => 1]);
        }

        return $u;
    }
}
