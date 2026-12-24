<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE reservations DROP CONSTRAINT reservations_status_check,
 ADD CONSTRAINT reservations_status_check CHECK(status IN ('held','confirmed','cancelled','expired','checked_in','checked_out','no_show')),
 ADD COLUMN checked_in_at timestamptz, ADD COLUMN checked_out_at timestamptz,
 ADD COLUMN identity_verified_by uuid REFERENCES users, ADD COLUMN late_note varchar(300),
 ADD COLUMN absence_reason varchar(300);
CREATE UNIQUE INDEX one_current_stay ON reservations(tenant_id,unit_id) WHERE status='checked_in';
ALTER TABLE stay_nights ADD COLUMN occupied_at timestamptz,
 ADD COLUMN adjustment_idr bigint NOT NULL DEFAULT 0 CHECK(adjustment_idr BETWEEN 0 AND price_idr);
CREATE TABLE tasks(
 id uuid PRIMARY KEY, tenant_id uuid NOT NULL, unit_id uuid NOT NULL, reservation_id uuid,
 kind text NOT NULL CHECK(kind IN ('turnover','repair')),
 instructions varchar(300) NOT NULL, assigned_membership_id uuid,
 status text NOT NULL DEFAULT 'open' CHECK(status IN ('open','in_progress','review','done')),
 due_at timestamptz NOT NULL, started_at timestamptz, completed_at timestamptz,
 completed_by uuid REFERENCES users, reviewed_by uuid REFERENCES users,
 version int NOT NULL DEFAULT 1,created_at timestamp,updated_at timestamp,
 FOREIGN KEY(tenant_id,unit_id) REFERENCES units(tenant_id,id),
 FOREIGN KEY(tenant_id,unit_id,reservation_id) REFERENCES reservations(tenant_id,unit_id,id),
 FOREIGN KEY(tenant_id,assigned_membership_id) REFERENCES memberships(tenant_id,id),
 CHECK((kind='turnover')=(reservation_id IS NOT NULL)),UNIQUE(tenant_id,reservation_id,kind)
);
CREATE INDEX task_queue ON tasks(tenant_id,unit_id,status,due_at);
SQL);
    }

    public function down(): void
    {
        if (DB::table('tasks')->exists() || DB::table('reservations')->whereNotNull('late_note')->exists()) {
            throw new RuntimeException('Data operasional masih digunakan.');
        }
        DB::unprepared("DROP TABLE tasks; DROP INDEX one_current_stay; ALTER TABLE stay_nights DROP COLUMN occupied_at,DROP COLUMN adjustment_idr; ALTER TABLE reservations DROP CONSTRAINT reservations_status_check, ADD CONSTRAINT reservations_status_check CHECK(status IN ('held','confirmed','cancelled','expired')), DROP COLUMN checked_in_at,DROP COLUMN checked_out_at,DROP COLUMN identity_verified_by,DROP COLUMN late_note,DROP COLUMN absence_reason");
    }
};
