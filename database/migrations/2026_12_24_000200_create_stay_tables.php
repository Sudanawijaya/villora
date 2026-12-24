<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE policies ADD UNIQUE (tenant_id,property_id,id);
ALTER TABLE units ADD UNIQUE (tenant_id,property_id,id);
CREATE TABLE quotes (
 id uuid PRIMARY KEY, tenant_id uuid NOT NULL, property_id uuid NOT NULL, unit_id uuid NOT NULL,
 check_in date NOT NULL, check_out date NOT NULL, guests_count integer NOT NULL CHECK(guests_count BETWEEN 1 AND 50),
 nightly_rates jsonb NOT NULL, total_idr bigint NOT NULL CHECK(total_idr>0), policy_id uuid NOT NULL,
 session_hash char(64) NOT NULL, created_at timestamptz NOT NULL, expires_at timestamptz NOT NULL,
 CHECK(check_out-check_in BETWEEN 1 AND 30),
 FOREIGN KEY(tenant_id,property_id,unit_id) REFERENCES units(tenant_id,property_id,id),
 FOREIGN KEY(tenant_id,property_id,policy_id) REFERENCES policies(tenant_id,property_id,id)
);
CREATE INDEX quotes_expiry ON quotes(expires_at);
CREATE TABLE blocks (
 id uuid PRIMARY KEY, tenant_id uuid NOT NULL, unit_id uuid NOT NULL, start_date date NOT NULL, end_date date NOT NULL,
 reason varchar(300) NOT NULL, created_by uuid NOT NULL REFERENCES users(id), created_at timestamptz NOT NULL,
 released_at timestamptz, released_by uuid REFERENCES users(id), release_reason varchar(300),
 UNIQUE(tenant_id,unit_id,id), CHECK(end_date>start_date),
 FOREIGN KEY(tenant_id,unit_id) REFERENCES units(tenant_id,id)
);
CREATE TABLE allocations (
 tenant_id uuid NOT NULL, unit_id uuid NOT NULL, stay_date date NOT NULL, block_id uuid NOT NULL,
 PRIMARY KEY(tenant_id,unit_id,stay_date),
 FOREIGN KEY(tenant_id,unit_id,block_id) REFERENCES blocks(tenant_id,unit_id,id)
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE allocations,blocks,quotes; ALTER TABLE policies DROP CONSTRAINT policies_tenant_id_property_id_id_key; ALTER TABLE units DROP CONSTRAINT units_tenant_id_property_id_id_key');
    }
};
