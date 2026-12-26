<?php

namespace App\Http\Controllers;

use App\Domain\Booking\Reservations;
use App\Domain\Booking\Stay;
use App\Domain\Concierge\Answer;
use App\Domain\Concierge\Knowledge;
use App\Domain\Concierge\PublicGuide;
use App\Domain\Concierge\Question;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ConciergeController extends Controller
{
    public function __invoke(Request $request)
    {
        $d = $request->validate(['slug' => 'required|string|max:80', 'property' => 'required|uuid', 'unit' => 'nullable|uuid', 'message' => 'required|string|max:450', 'language' => 'required|in:id,en', 'conversation' => 'required|uuid']);
        $site = Tenant::where('slug', $d['slug'])->where('status', 'active')->firstOrFail();
        $p = $site->properties()->where('publication_status', 'published')->findOrFail($d['property']);
        $catalog = Stay::catalog($site)->where('property_id', $p->id);
        if (! empty($d['unit'])) {
            $catalog->whereKey($d['unit']);
            (clone $catalog)->firstOrFail();
        }
        $key = 'concierge.'.hash('sha256', implode('|', [$site->id, $p->id, $d['unit'] ?? '', $request->user()?->id, $d['conversation'], $d['language']]));
        $limit = 'ask:'.$request->session()->getId();
        abort_if(RateLimiter::tooManyAttempts($limit, 60), 429);
        RateLimiter::hit($limit, 3600);
        $previous = $request->session()->get($key, []);
        if (($previous['until'] ?? 0) < time()) {
            $previous = [];
        }
        [$intent,$state] = Question::parse($d['message'], $previous);
        $en = $d['language'] === 'en';
        $reply = function ($message, $extras = []) use (&$intent) {
            return response()->json($extras + ['intent' => $intent, 'message' => $message, 'model' => 'local', 'units' => [], 'source' => null], 200, ['Cache-Control' => 'no-store']);
        };
        if ($intent === 'deny') {
            return $reply($en ? 'I can only help with public villa information.' : 'Saya hanya dapat membantu dengan informasi publik vila.');
        }
        // Keep computed facts and citations under Laravel's control.
        $guide = function (string $message, array $extras = [], ?string $alternative = null) use ($reply, $d, $en) {
            $choices = $alternative ? [$message, $alternative] : [$message];
            $sources = [];
            foreach ($choices as $index => $choice) {
                $sources[] = ['id' => "guide:$index", 'title' => $en ? 'Guest guidance' : 'Panduan tamu', 'text' => preg_replace('/\s+/u', ' ', $choice)];
            }
            $terms = array_intersect(Knowledge::words($d['message']), Knowledge::words(implode(' ', $choices)));
            $result = Answer::select('faq', $d['language'], $sources, array_slice(array_values($terms), 0, 32));
            unset($result['source']);

            return $reply($result['excerpt'], $extras + $result);
        };
        if ($intent === 'invalid_count') {
            return $guide($en ? 'Choose 1–50 guests.' : 'Masukkan 1–50 tamu.');
        }
        if ($intent === 'overview') {
            $options = PublicGuide::options($catalog, $state)->orderBy('name')->limit(5)->get();
            if ($options->isEmpty()) {
                return $guide($en ? 'No published villas match these preferences.' : 'Belum ada vila yang sesuai dengan pilihan ini.');
            }
            $summary = PublicGuide::summary($options, $p, $en);

            return $guide($summary, ['source' => ['id' => 'catalog', 'title' => $p->name, 'text' => $summary]]);
        }
        if ($intent === 'search' && ! isset($state['dates']) && ! isset($state['guests']) && preg_match('/jam|kapan|pukul|biaya|hours|when|time|cost/iu', $d['message']) && Knowledge::search($p, $d['language'], $d['message'])) {
            $intent = 'faq';
        }
        if ($intent === 'search' || $intent === 'invalid_dates') {
            $range = $state['dates'] ?? [];
            $guests = $state['guests'] ?? null;
            if ($range) {
                try {
                    Validator::make(['dates' => $range], ['dates' => 'array|size:2', 'dates.*' => 'date_format:Y-m-d|before:9999-01-01'])->validate();
                    $dates = Stay::nights(...$range);
                    if ($range[0] < now($p->timezone)->toDateString()) {
                        $intent = 'invalid_dates';
                    }
                } catch (ValidationException) {
                    $intent = 'invalid_dates';
                }
            }
            if ($intent === 'invalid_dates') {
                unset($state['dates']);
            }
            $state['until'] = time() + 1800;
            $request->session()->put($key, $state);
            if ($intent === 'invalid_dates') {
                return $guide($en ? 'Send two valid dates (YYYY-MM-DD), up to 30 nights, starting today or later.' : 'Kirim dua tanggal valid (YYYY-MM-DD), mulai hari ini atau setelahnya, maksimal 30 malam.');
            }
            $catalog = PublicGuide::options($catalog, $state);
            $complete = $guests && $range;
            if ($complete) {
                foreach (DB::table('reservations')->where('tenant_id', $site->id)->where('property_id', $p->id)->where('status', 'held')->where('expires_at', '<=', now())->distinct()->pluck('unit_id') as $id) {
                    Reservations::expire($id);
                }
                $catalog->whereDoesntHave('allocations', fn ($q) => $q->whereIn('stay_date', $dates))->with(['rates' => fn ($q) => $q->whereIn('stay_date', $dates)]);
            }
            $units = [];
            foreach ($catalog->orderBy('name')->lazy(20) as $u) {
                $nights = $complete ? Stay::price($u, $dates, $guests) : [];
                if ($nights === null) {
                    continue;
                }
                $params = $complete ? ['check_in' => $range[0], 'check_out' => $range[1], 'guests' => $guests] : [];
                $photo = $u->media->sortBy('sort_order')->first();
                $units[] = ['photo' => $photo ? "/stay/$site->slug/units/$u->id/photos/$photo->id" : null, 'name' => $u->name, 'capacity' => $u->max_guests, 'amenities' => $u->amenities->pluck('name'), 'nights' => $nights, 'total_idr' => $complete ? array_sum(array_column($nights, 'price_idr')) : null, 'url' => "/stay/$site->slug/units/$u->id".($params ? '?'.http_build_query($params) : '')];
                if (count($units) === 5) {
                    break;
                }
            }
            $message = match (true) {
                ! $units => $en ? 'No matching villas. Try other filters or dates.' : 'Belum ada vila yang cocok. Coba ubah kriteria atau tanggal.',
                ! $guests => $en ? 'How many guests will be staying?' : 'Untuk berapa orang?',
                ! $range => $en ? 'Which dates should I check?' : 'Kapan tanggal masuk dan keluar yang ingin dicek?',
                default => $en ? "Available for $guests guests. Dates are not held yet." : "Tersedia untuk $guests tamu. Tanggal belum dikunci."
            };

            $alternative = null;
            if ($units) {
                $first = $units[0];
                $detail = $complete
                    ? 'Rp'.number_format($first['total_idr'], 0, ',', '.')
                    : ($en ? 'Up to '.$first['capacity'].' guests' : 'Maksimal '.$first['capacity'].' tamu');
                $alternative = $first['name']." · $detail. $message";
            }

            return $guide($message, ['units' => $units, 'checked' => now($p->timezone)->format('d M Y · H:i').' '.$p->timezone, 'dates' => $range, 'source' => ['id' => 'catalog', 'title' => $en ? 'Live catalogue' : 'Katalog langsung', 'text' => $p->name]], $alternative);
        }
        $policy = $p->policyVersions()->where('tenant_id', $site->id)->where('effective_at', '<=', now())->orderByDesc('version')->first();
        $items = $intent === 'faq' ? Question::outsideItems($d['message']) : [];
        $sleeping = $intent === 'faq' && ! $items ? Question::sleepingTopic($d['message']) : null;
        $query = $sleeping ?? $d['message'];
        if ($items) {
            $names = $en ? ['food' => 'food', 'drink' => 'drinks'] : ['food' => 'makanan', 'drink' => 'minuman'];
            $topic = implode($en ? ' and ' : ' dan ', array_intersect_key($names, array_flip($items)));
            $query = $en ? "outside $topic" : "$topic dari luar";
        }
        $sources = Knowledge::search($p, $d['language'], $query);
        if ($items) {
            $matches = fn ($text) => ! array_diff($items, Question::outsideItems($text));
            $sources = array_values(array_filter($sources, fn ($s) => $matches($s['title'].' '.$s['text'])));
            if (! $sources && $policy && $matches($policy->house_rules ?? '')) {
                $sources[] = ['id' => "policy:$policy->id:rules", 'title' => $en ? 'House rules' : 'Aturan vila', 'text' => $policy->house_rules];
            }
            if (! $sources) {
                $kitchen = PublicGuide::options($catalog, $state)->whereHas('amenities', fn ($q) => $q->where('code', 'kitchen'))->orderBy('name')->first();

                return $guide(PublicGuide::food($kitchen, $en, $query), ['source' => $kitchen ? [
                    'id' => 'catalog', 'title' => $p->name, 'text' => $kitchen->name.($en ? ' · Kitchen' : ' · Dapur'),
                ] : null]);
            }
        }
        if ($policy && $intent !== 'faq') {
            $text = match ($intent) {
                'arrival' => 'Check-in · '.substr($p->check_in_time, 0, 5).' '.$p->timezone,
                'departure' => 'Check-out · '.substr($p->check_out_time, 0, 5).' '.$p->timezone,
                'cancellation' => $policy->cancellation_terms,
                default => $policy->house_rules
            };
            $sources = [['id' => "policy:$policy->id:$intent", 'title' => ($en ? 'Stay policy' : 'Kebijakan menginap')." · v$policy->version", 'text' => $text]];
        }
        if (! $sources && $intent === 'faq') {
            $sources = PublicGuide::descriptions(PublicGuide::options(clone $catalog, $state), $query);
        }
        if (! $sources && $sleeping) {
            $label = $en ? $sleeping : ($sleeping === 'beds' ? 'kasur' : 'kamar tidur');
            $missing = $en
                ? "I couldn’t find the number of $label in the published details. Please confirm with the host."
                : "Jumlah $label belum tercantum di informasi vila. Silakan konfirmasi dengan pengelola.";
            $unit = PublicGuide::options($catalog, $state)->orderBy('name')->first();
            if (! $unit) {
                return $guide($missing);
            }
            $capacity = $en ? "$unit->name accommodates up to $unit->max_guests guests." : "Kapasitas $unit->name maksimal $unit->max_guests tamu.";

            return $guide("$missing $capacity", ['source' => ['id' => 'catalog', 'title' => $p->name, 'text' => $capacity]], "$capacity $missing");
        }
        if (! $sources) {
            $clarify = $en ? 'Could you rephrase your question? I can check villa facilities, prices or stay policies.' : 'Bisa perjelas pertanyaannya? Saya bisa membantu mengecek fasilitas, harga, atau aturan vila.';
            $missing = $en ? 'I couldn’t verify this from the published information. Please check with the host.' : 'Saya belum menemukan jawabannya di informasi vila yang tersedia. Silakan konfirmasi dengan pengelola.';

            return $guide($clarify, [], $missing);
        }
        // Share only matching vocabulary from approved public text, never raw guest messages.
        $terms = array_values(array_intersect(Knowledge::words($d['message']), Knowledge::words(implode(' ', array_column($sources, 'title')).' '.implode(' ', array_column($sources, 'text')))));
        $result = Answer::select($intent, $d['language'], $sources, array_slice($terms, 0, 32));
        $message = $result['excerpt'];
        if (in_array($intent, ['arrival', 'departure'])) {
            $message .= $en ? '. Please confirm exceptions with the property team.' : '. Untuk waktu lain, mohon konfirmasi dengan pengelola.';
        }

        return $reply($message, ['source' => $result['source'], 'model' => $result['model'], 'model_version' => $result['model_version'], 'fallback' => $result['fallback']]);
    }
}
