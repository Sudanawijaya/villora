<?php

namespace App\Domain\Concierge;

use App\Models\Property;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class Knowledge
{
    const MODEL = 'concept-hash-id-en-v1';

    public static function words(string $text): array
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/\b(?:kasur|ranjang|tempat\s+tidur|beds?|mattress(?:es)?)(?:nya)?\b/u', 'beds', $text);
        $text = preg_replace('/\b(?:kamar\s+tidur|bedrooms?)(?:nya)?\b/u', 'bedrooms', $text);
        foreach (['pets' => 'hewan|anjing|kucing|dogs?|cats?|pets?|binatang', 'transport' => 'antar jemput|jemput|shuttle|pickup|transfer', 'airport' => 'bandara|airport', 'breakfast' => 'sarapan|breakfast', 'parking' => 'parkir|parking', 'pool' => 'kolam|pool', 'smoke' => 'rokok|merokok|smoking|smoke', 'wifi' => 'wi-fi|wifi|internet', 'children' => 'anak|kids|children', 'cancel' => 'cancel\w*|pembatalan|batal\w*|refund', 'service' => 'layanan|service', 'hours' => 'hours|jam|pukul'] as $key => $pattern) {
            $text = preg_replace('/\b('.$pattern.')\b/u', $key, $text);
        }

        return array_values(array_unique(array_diff(preg_split('/[^\pL\d]+/u', $text, -1, PREG_SPLIT_NO_EMPTY), explode(' ', 'a the is are can do you my we there what when i for in at on of with to how much have your any this and it does where about please allowed villa vila ada apa apakah bisa boleh bawa saya berapa di ke ya mau untuk itu ini yang kapan dari dan dengan bagaimana tersedia tidak atau berapa kah dong punya ingin kalau ada berapa seperti nya dibawa layanan'))));
    }

    public static function vector(array $terms): array
    {
        $v = array_fill(0, 256, 0);
        foreach ($terms as $term) {
            $v[abs(crc32($term)) % 256]++;
        }

        return $v;
    }

    public static function index(object $doc): void
    {
        $pg = Schema::hasColumn('concierge_chunks', 'features');
        DB::transaction(function () use ($doc, $pg) {
            DB::table('concierge_chunks')->where('tenant_id', $doc->tenant_id)->where('property_id', $doc->property_id)->where('document_id', $doc->id)->delete();
            $i = 0;
            foreach (preg_split('/\R(?=#+\s)/u', $doc->body) as $section) {
                $words = preg_split('/\s+/u', trim($section));
                for ($n = 0; $n < count($words); $n += 230) {
                    $body = implode(' ', array_slice($words, $n, 250));
                    $vector = json_encode(self::vector(self::words("$doc->title $body")));
                    DB::table('concierge_chunks')->insert(['tenant_id' => $doc->tenant_id, 'property_id' => $doc->property_id, 'document_id' => $doc->id, 'part' => ++$i, 'model' => self::MODEL, 'body' => $body, 'embedding' => $vector] + ($pg ? ['features' => $vector] : []));
                    if ($n + 250 >= count($words)) {
                        break;
                    }
                }
            }
        });
    }

    public static function search(Property $p, string $language, string $question): array
    {
        $terms = self::words($question);
        if (! $terms) {
            return [];
        }
        $v = self::vector($terms);
        $pg = Schema::hasColumn('concierge_chunks', 'features');
        $query = DB::table('concierge_chunks as c')->join('concierge_documents as d', 'd.id', '=', 'c.document_id')
            ->where('c.tenant_id', $p->tenant_id)->where('c.property_id', $p->id)->where('c.model', self::MODEL)->where('d.language', $language)->where('d.audience', 'public')->whereNull('d.archived_at')->where('d.effective_at', '<=', now())->where(fn ($q) => $q->whereNull('d.expires_at')->orWhere('d.expires_at', '>', now()))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('concierge_documents as newer')->whereColumn('newer.property_id', 'd.property_id')->whereColumn('newer.title', 'd.title')->whereColumn('newer.language', 'd.language')->whereColumn('newer.version', '>', 'd.version')->where('newer.effective_at', '<=', now()))
            ->select('d.id', 'd.title', 'd.version', 'c.part', 'c.body', 'c.embedding');
        if ($pg) {
            $query->selectRaw('1-(c.features <=> ?::vector) as similarity', [json_encode($v)]);
        }
        $hits = [];
        foreach ($query->cursor() as $row) {
            $title = self::words($row->title);
            $all = array_unique([...$title, ...self::words($row->body)]);
            $match = count(array_intersect($terms, $all));
            if (! $match || (! $title && $match < count($terms)) || ($title && ! array_intersect($terms, $title) && $match < min(2, count($terms)))) {
                continue;
            }
            $vec = json_decode($row->embedding, true);
            $dot = $norm = $length = 0;
            if (! isset($row->similarity)) {
                foreach ($v as $i => $x) {
                    $dot += $x * $vec[$i];
                    $norm += $vec[$i] ** 2;
                    $length += $x ** 2;
                }
            }
            $score = $match / count($terms) + count(array_intersect($title, $terms)) + ($row->similarity ?? ($dot / sqrt(max(1, $length * $norm))));
            $hits[] = ['id' => "faq:$row->id:$row->part", 'title' => "$row->title · v$row->version", 'text' => $row->body, 'score' => $score];
        }

        return collect($hits)->sortByDesc('score')->take(5)->map(fn ($h) => array_diff_key($h, ['score' => true]))->values()->all();
    }
}
