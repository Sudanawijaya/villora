<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE concierge_documents (
 id uuid PRIMARY KEY, tenant_id uuid NOT NULL, property_id uuid NOT NULL,
 title varchar(120) NOT NULL, body text NOT NULL, language text NOT NULL CHECK(language IN ('id','en')),
 audience text NOT NULL DEFAULT 'public' CHECK(audience IN ('public','staff')),
 version int NOT NULL, effective_at timestamptz NOT NULL, expires_at timestamptz, archived_at timestamptz,
 created_by uuid NOT NULL REFERENCES users, created_at timestamptz NOT NULL DEFAULT now(),
 FOREIGN KEY(tenant_id,property_id) REFERENCES properties(tenant_id,id),
 UNIQUE(property_id,language,title,version), UNIQUE(tenant_id,property_id,id),
 CHECK(expires_at IS NULL OR expires_at>effective_at)
);
CREATE TABLE concierge_chunks (
 tenant_id uuid NOT NULL,property_id uuid NOT NULL,document_id uuid NOT NULL,part int NOT NULL,
 body text NOT NULL, model text NOT NULL, embedding jsonb NOT NULL,
 PRIMARY KEY(document_id,part),
 FOREIGN KEY(tenant_id,property_id,document_id) REFERENCES concierge_documents(tenant_id,property_id,id) ON DELETE CASCADE
);
SQL);
        if (DB::table('pg_extension')->where('extname', 'vector')->exists()) {
            DB::statement('ALTER TABLE concierge_chunks ADD COLUMN features vector(256)');
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE concierge_chunks,concierge_documents');
    }
};
