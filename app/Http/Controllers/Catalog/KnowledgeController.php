<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Concierge\Knowledge;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class KnowledgeController extends CatalogController
{
    public function index(Request $request, string $tenant, string $property)
    {
        $a = $this->access($request);
        abort_unless($a->editsCatalog(), 403);
        $p = $a->property($property);

        return $this->page($request, $a, 'Knowledge', ['property' => $p->only('id', 'name', 'timezone'), 'entries' => DB::table('concierge_documents')->where('tenant_id', $p->tenant_id)->where('property_id', $p->id)->orderByDesc('created_at')->limit(100)->get(['id', 'title', 'body', 'version', 'language', 'effective_at', 'expires_at', 'archived_at'])]);
    }

    public function publish(Request $request, string $tenant, string $property, ?string $document = null)
    {
        $a = $this->access($request);
        abort_unless($a->editsCatalog(), 403);
        $p = $a->property($property);
        DB::transaction(function () use ($p, $request, $document) {
            $p->newQuery()->whereKey($p->id)->lockForUpdate()->firstOrFail();
            $docs = DB::table('concierge_documents')->where('tenant_id', $p->tenant_id)->where('property_id', $p->id);
            if ($document) {
                $docs->where('id', $document)->firstOrFail();
                $docs->update(['archived_at' => now()]);

                return;
            }
            $data = $request->validate(['title' => 'required|string|max:120', 'body' => 'required|string|max:12000', 'language' => 'required|in:en,id', 'effective_at' => 'nullable|date_format:Y-m-d\TH:i', 'expires_at' => 'nullable|date_format:Y-m-d\TH:i']);
            foreach (['effective_at', 'expires_at'] as $key) {
                $data[$key] = empty($data[$key]) ? null : CarbonImmutable::parse($data[$key], $p->timezone)->utc();
            }
            $data['effective_at'] ??= now();
            if ($data['expires_at'] && $data['expires_at'] <= $data['effective_at']) {
                throw ValidationException::withMessages(['expires_at' => 'Waktu berakhir harus setelah waktu terbit.']);
            }
            $version = 1 + $docs->where('title', $data['title'])->where('language', $data['language'])->max('version');
            $id = (string) Str::uuid();
            $row = $data + ['id' => $id, 'tenant_id' => $p->tenant_id, 'property_id' => $p->id, 'version' => $version, 'created_by' => $request->user()->id];
            DB::table('concierge_documents')->insert($row);
            Knowledge::index((object) $row);
        });

        return back();
    }
}
