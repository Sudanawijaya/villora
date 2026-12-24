<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Composite foreign keys protect the tenant boundary even if application code makes a mistake.
        DB::unprepared(<<<'SQL'
            CREATE TABLE tenants (
                id uuid PRIMARY KEY, name varchar(120) NOT NULL, slug varchar(80) NOT NULL UNIQUE,
                status varchar(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active','suspended')),
                currency char(3) NOT NULL DEFAULT 'IDR' CHECK (currency = 'IDR'),
                created_at timestamp, updated_at timestamp
            );
            CREATE TABLE memberships (
                id uuid PRIMARY KEY, tenant_id uuid NOT NULL REFERENCES tenants(id),
                user_id uuid NOT NULL REFERENCES users(id),
                role varchar(24) NOT NULL CHECK (role IN ('owner','manager','receptionist','housekeeping','maintenance','finance')),
                status varchar(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active','inactive')),
                created_at timestamp, updated_at timestamp,
                UNIQUE (tenant_id,id), UNIQUE (tenant_id,user_id)
            );
            CREATE INDEX memberships_user_status ON memberships(user_id,status);
            CREATE TABLE properties (
                id uuid PRIMARY KEY, tenant_id uuid NOT NULL REFERENCES tenants(id),
                name varchar(120) NOT NULL, slug varchar(80) NOT NULL,
                timezone varchar(80) NOT NULL DEFAULT 'Asia/Makassar',
                check_in_time time NOT NULL DEFAULT '14:00', check_out_time time NOT NULL DEFAULT '11:00',
                address varchar(500) NOT NULL,
                publication_status varchar(20) NOT NULL DEFAULT 'draft' CHECK (publication_status IN ('draft','published')),
                created_at timestamp, updated_at timestamp, UNIQUE (tenant_id,id), UNIQUE (tenant_id,slug)
            );
            CREATE TABLE assignments (
                id uuid PRIMARY KEY, tenant_id uuid NOT NULL REFERENCES tenants(id),
                membership_id uuid NOT NULL, property_id uuid NOT NULL,
                created_at timestamp, updated_at timestamp,
                FOREIGN KEY (tenant_id,membership_id) REFERENCES memberships(tenant_id,id),
                FOREIGN KEY (tenant_id,property_id) REFERENCES properties(tenant_id,id),
                UNIQUE (tenant_id,membership_id,property_id)
            );
            CREATE TABLE units (
                id uuid PRIMARY KEY, tenant_id uuid NOT NULL REFERENCES tenants(id), property_id uuid NOT NULL,
                code varchar(30) NOT NULL, name varchar(120) NOT NULL, description text,
                max_guests smallint NOT NULL CHECK (max_guests BETWEEN 1 AND 50),
                base_rate_idr bigint NOT NULL CHECK (base_rate_idr BETWEEN 1 AND 100000000000),
                cleaning_status varchar(20) NOT NULL DEFAULT 'ready' CHECK (cleaning_status IN ('ready','dirty','cleaning')),
                active_from date NOT NULL, active_until date, published_at timestamp,
                safety_hold boolean NOT NULL DEFAULT false, created_at timestamp, updated_at timestamp,
                CHECK (active_until IS NULL OR active_until >= active_from),
                UNIQUE (tenant_id,id), UNIQUE (property_id,code),
                FOREIGN KEY (tenant_id,property_id) REFERENCES properties(tenant_id,id)
            );
            CREATE INDEX units_tenant_property ON units(tenant_id,property_id);
            CREATE TABLE rates (
                id uuid PRIMARY KEY, tenant_id uuid NOT NULL REFERENCES tenants(id), unit_id uuid NOT NULL,
                stay_date date NOT NULL, amount_idr bigint NOT NULL CHECK (amount_idr BETWEEN 1 AND 100000000000),
                created_at timestamp, updated_at timestamp,
                FOREIGN KEY (tenant_id,unit_id) REFERENCES units(tenant_id,id), UNIQUE (tenant_id,unit_id,stay_date)
            );
            CREATE TABLE amenities (id uuid PRIMARY KEY, code varchar(40) NOT NULL UNIQUE, name varchar(80) NOT NULL);
            CREATE TABLE unit_amenities (
                tenant_id uuid NOT NULL, unit_id uuid NOT NULL, amenity_id uuid NOT NULL REFERENCES amenities(id),
                FOREIGN KEY (tenant_id,unit_id) REFERENCES units(tenant_id,id), PRIMARY KEY (tenant_id,unit_id,amenity_id)
            );
            CREATE TABLE media (
                id uuid PRIMARY KEY, tenant_id uuid NOT NULL REFERENCES tenants(id), unit_id uuid NOT NULL,
                object_key varchar(255) NOT NULL UNIQUE, alt varchar(180) NOT NULL,
                mime_type varchar(40) NOT NULL, sort_order integer NOT NULL DEFAULT 0 CHECK (sort_order >= 0),
                created_at timestamp, updated_at timestamp,
                FOREIGN KEY (tenant_id,unit_id) REFERENCES units(tenant_id,id)
            );
            CREATE TABLE policies (
                id uuid PRIMARY KEY, tenant_id uuid NOT NULL REFERENCES tenants(id), property_id uuid NOT NULL,
                version integer NOT NULL CHECK (version > 0), effective_at timestamp NOT NULL,
                cancellation_terms text NOT NULL, house_rules text NOT NULL, created_at timestamp, updated_at timestamp,
                FOREIGN KEY (tenant_id,property_id) REFERENCES properties(tenant_id,id), UNIQUE (tenant_id,property_id,version)
            );
            CREATE TABLE audit_events (
                id uuid PRIMARY KEY, tenant_id uuid NOT NULL REFERENCES tenants(id), actor_id uuid NOT NULL REFERENCES users(id),
                action varchar(80) NOT NULL, entity_type varchar(40) NOT NULL, entity_id uuid NOT NULL,
                safe_changes jsonb NOT NULL, occurred_at timestamp NOT NULL, request_id uuid NOT NULL
            );
            CREATE INDEX audit_tenant_time ON audit_events(tenant_id,occurred_at);
            SQL);

        foreach ([
            'private_pool' => 'Kolam renang privat', 'wifi' => 'Wi-Fi', 'ac' => 'AC',
            'kitchen' => 'Dapur', 'parking' => 'Parkir', 'garden' => 'Taman',
            'workspace' => 'Ruang kerja', 'breakfast' => 'Sarapan',
        ] as $code => $name) {
            DB::table('amenities')->insert(['id' => (string) Str::uuid(), 'code' => $code, 'name' => $name]);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE audit_events, policies, media, unit_amenities, amenities, rates, units, assignments, properties, memberships, tenants');
    }
};
