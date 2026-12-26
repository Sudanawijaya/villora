<?php

namespace App\Domain\Concierge;

use App\Models\Property;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class PublicGuide
{
    public static function descriptions(Builder $catalog, string $query): array
    {
        $terms = Knowledge::words($query);
        $sources = [];
        if (! $terms) {
            return [];
        }
        foreach ($catalog->withoutEagerLoads()->orderBy('name')->lazy(30) as $unit) {
            $lines = preg_split('/\R+|(?<=[.!?])\s+/u', trim((string) $unit->description));
            $matches = [];
            foreach ($lines as $line) {
                if (mb_strlen($line) <= 900 && array_intersect($terms, Knowledge::words($line))) {
                    $matches[] = "$unit->name: $line";
                }
            }
            if ($matches) {
                $sources[] = ['id' => "unit:$unit->id", 'title' => $unit->name, 'text' => implode("\n", array_slice($matches, 0, 5))];
            }
            if (count($sources) === 5) {
                break;
            }
        }

        return $sources;
    }

    public static function options(Builder $catalog, array $state): Builder
    {
        $catalog->where('max_guests', '>=', $state['guests'] ?? 1);
        foreach ($state['features'] ?? [] as $feature) {
            $catalog->whereHas('amenities', fn ($q) => $q->where('code', $feature));
        }

        return $catalog;
    }

    public static function summary(Collection $units, Property $property, bool $en): string
    {
        $labels = $en
            ? ['private_pool' => 'private pool', 'kitchen' => 'kitchen', 'garden' => 'garden', 'parking' => 'parking', 'breakfast' => 'breakfast', 'workspace' => 'workspace']
            : ['private_pool' => 'kolam renang pribadi', 'kitchen' => 'dapur', 'garden' => 'taman', 'parking' => 'parkir', 'breakfast' => 'sarapan', 'workspace' => 'ruang kerja'];
        $labels += ['ac' => 'AC', 'wifi' => 'Wi-Fi'];
        $lines = [];
        foreach ($units as $unit) {
            $features = $unit->amenities->map(fn ($item) => $labels[$item->code] ?? $item->name)->implode(', ');
            $lines[] = ($en ? "$unit->name sleeps up to $unit->max_guests guests." : "$unit->name menampung hingga $unit->max_guests tamu.")
                .($features ? ($en ? " Amenities include $features." : " Fasilitasnya meliputi $features.") : '');
        }
        $in = substr($property->check_in_time, 0, 5);
        $out = substr($property->check_out_time, 0, 5);
        $lines[] = $en ? "Check-in at $in and check-out at $out ($property->timezone)." : "Check-in pukul $in dan check-out pukul $out ($property->timezone).";

        return implode(' ', $lines);
    }

    public static function food(?Unit $unit, bool $en, string $topic): string
    {
        if ($en) {
            return ($unit ? "$unit->name has a kitchen. " : '')
                ."I couldn’t verify the policy on $topic. Please check with the host before bringing your own.";
        }

        return ($unit ? "$unit->name memiliki dapur. " : '')
            ."Saya belum menemukan aturan tentang $topic. Sebelum membawanya, mohon konfirmasi dengan pengelola vila.";
    }
}
