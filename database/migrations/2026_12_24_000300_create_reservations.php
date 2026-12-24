<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE quotes ADD UNIQUE(tenant_id,unit_id,id);
ALTER TABLE audit_events ALTER COLUMN actor_id DROP NOT NULL;
CREATE TABLE guests(id uuid PRIMARY KEY,tenant_id uuid REFERENCES tenants NOT NULL,name varchar(120) NOT NULL,email varchar(254) NOT NULL,phone varchar(32),UNIQUE(tenant_id,id));
CREATE TABLE reservations(
 id uuid PRIMARY KEY,tenant_id uuid NOT NULL,unit_id uuid NOT NULL,property_id uuid NOT NULL,quote_id uuid UNIQUE NOT NULL,
 guest_id uuid NOT NULL,code varchar(24) UNIQUE NOT NULL,session_hash char(64) NOT NULL,
 check_in date NOT NULL,check_out date NOT NULL,guests_count integer NOT NULL,total_idr bigint NOT NULL CHECK(total_idr>0),
 policy_snapshot jsonb NOT NULL,arrival_at timestamptz NOT NULL,expires_at timestamptz NOT NULL,created_at timestamptz NOT NULL,
 status text NOT NULL CHECK(status IN ('held','confirmed','expired','cancelled')),cancel_reason varchar(400),cancelled_at timestamptz,
 UNIQUE(tenant_id,id),UNIQUE(tenant_id,unit_id,id),
 FOREIGN KEY(tenant_id,unit_id,quote_id) REFERENCES quotes(tenant_id,unit_id,id),
 FOREIGN KEY(tenant_id,property_id,unit_id) REFERENCES units(tenant_id,property_id,id),
 FOREIGN KEY(tenant_id,guest_id) REFERENCES guests(tenant_id,id)
);
CREATE INDEX held_expiry ON reservations(expires_at) WHERE status='held';
CREATE INDEX reservations_scope ON reservations(tenant_id,property_id,created_at);
ALTER TABLE allocations ALTER COLUMN block_id DROP NOT NULL,ADD COLUMN reservation_id uuid,
 ADD CONSTRAINT one_source CHECK((block_id IS NULL) <> (reservation_id IS NULL)),
 ADD CONSTRAINT booking_source FOREIGN KEY(tenant_id,unit_id,reservation_id) REFERENCES reservations(tenant_id,unit_id,id);
CREATE TABLE stay_nights(tenant_id uuid NOT NULL,reservation_id uuid NOT NULL,stay_date date NOT NULL,price_idr bigint NOT NULL CHECK(price_idr>0),
 PRIMARY KEY(reservation_id,stay_date),FOREIGN KEY(tenant_id,reservation_id) REFERENCES reservations(tenant_id,id));
CREATE TABLE payments(id uuid PRIMARY KEY,tenant_id uuid NOT NULL,reservation_id uuid NOT NULL,merchant_ref text UNIQUE NOT NULL,
 provider text NOT NULL DEFAULT 'simulator',method text NOT NULL,amount_idr bigint NOT NULL CHECK(amount_idr>0),currency char(3) NOT NULL DEFAULT 'IDR',
 status text NOT NULL CHECK(status IN ('pending','success','failed','expired')),created_at timestamptz NOT NULL,paid_at timestamptz,
 reconciliation_status text NOT NULL DEFAULT 'clear',UNIQUE(tenant_id,id),FOREIGN KEY(tenant_id,reservation_id) REFERENCES reservations(tenant_id,id));
CREATE UNIQUE INDEX one_pending ON payments(reservation_id) WHERE status='pending';
CREATE TABLE payment_events(event_id uuid PRIMARY KEY,tenant_id uuid NOT NULL,payment_id uuid NOT NULL,provider text NOT NULL DEFAULT 'simulator',
 payload_hash char(64) NOT NULL,disposition text NOT NULL,created_at timestamptz NOT NULL,FOREIGN KEY(tenant_id,payment_id) REFERENCES payments(tenant_id,id));
CREATE TABLE refunds(id uuid PRIMARY KEY,tenant_id uuid NOT NULL,payment_id uuid UNIQUE NOT NULL,amount_idr bigint NOT NULL CHECK(amount_idr>0),
 status text NOT NULL CHECK(status IN ('requested','approved','settled')),approved_by uuid REFERENCES users,settled_by uuid REFERENCES users,created_at timestamptz NOT NULL,settled_at timestamptz,
 FOREIGN KEY(tenant_id,payment_id) REFERENCES payments(tenant_id,id));
CREATE TABLE idempotency_keys(scope char(64) PRIMARY KEY,tenant_id uuid REFERENCES tenants NOT NULL,request_hash char(64) NOT NULL,result jsonb NOT NULL,created_at timestamptz NOT NULL);
CREATE TABLE outbox(event_key text PRIMARY KEY,tenant_id uuid NOT NULL,reservation_id uuid NOT NULL,kind text NOT NULL,attempts int DEFAULT 0 NOT NULL,next_attempt_at timestamptz NOT NULL,sent_at timestamptz,
 FOREIGN KEY(tenant_id,reservation_id) REFERENCES reservations(tenant_id,id));
CREATE TABLE guest_links(token_hash char(64) PRIMARY KEY,tenant_id uuid NOT NULL,reservation_id uuid NOT NULL,expires_at timestamptz NOT NULL,used_at timestamptz,
 FOREIGN KEY(tenant_id,reservation_id) REFERENCES reservations(tenant_id,id));
SQL);
    }

    public function down(): void
    {
        if (DB::table('reservations')->exists()) {
            throw new RuntimeException('Rollback ditolak karena terdapat transaksi.');
        }
        DB::unprepared('DROP TABLE guest_links,outbox,idempotency_keys,refunds,payment_events,payments,stay_nights; ALTER TABLE allocations DROP CONSTRAINT one_source,DROP CONSTRAINT booking_source,DROP COLUMN reservation_id,ALTER COLUMN block_id SET NOT NULL; DROP TABLE reservations,guests; ALTER TABLE quotes DROP CONSTRAINT quotes_tenant_id_unit_id_id_key; ALTER TABLE audit_events ALTER COLUMN actor_id SET NOT NULL');
    }
};
