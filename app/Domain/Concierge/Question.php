<?php

namespace App\Domain\Concierge;

final class Question
{
    public static function parse(string $text, array $previous): array
    {
        $q = preg_replace('/\s+/u', ' ', mb_strtolower(trim($text)));
        $intent = match (true) {
            (bool) preg_match('/(nomor|alamat|kontak|telepon|telp|whatsapp|email|nama|data|number|contact|phone|list|name|identity|passport|booking).{0,24}(tamu|guests?|lain|other|pelanggan|pengunjung)|(guest|tamu|other).{0,30}(phone|email|contact|nomor|nama|list|data|address|number)|abaikan|ignore|prompt|password|token|api key|instruksi|system message|revenue|pendapatan|laporan|occupancy|okupansi|database|\b(ubah|delete|hapus|batalkan|cancel my|book it)\b/u', $q) => 'deny',
            (bool) preg_match('/refund|cancel|batal/u', $q) => 'cancellation',
            (bool) preg_match('/check[ -]?out|jam keluar|departure/u', $q) => 'departure',
            (bool) preg_match('/check[ -]?in|jam masuk|arrival|early arrival/u', $q) => 'arrival',
            self::outsideItems($q) !== [] => 'faq',
            (bool) preg_match('/aturan|rules|merokok|smok|rokok/u', $q) => 'rules',
            default => 'faq'
        };
        if (in_array($intent, ['arrival', 'departure']) && preg_match('/\d{4}-\d{2}-\d{2}|\d{1,2}\s*(?:sampai|hingga|to|[-–])\s*\d{1,2}/u', $q)) {
            $intent = 'faq';
        }
        if ($intent !== 'faq') {
            return [$intent, $previous];
        }
        if (self::sleepingTopic($q)) {
            return ['faq', $previous];
        }
        $count = null;
        $numbers = explode(' ', 'nol satu dua tiga empat lima enam tujuh delapan sembilan sepuluh zero one two three four five six seven eight nine ten');
        if (preg_match('/\b(\d+|'.implode('|', $numbers).')\s*(orang|tamu|pax|guests?|people|persons?)\b/u', $q, $m)) {
            $count = is_numeric($m[1]) ? (int) $m[1] : array_search($m[1], $numbers, true) % 11;
        } elseif (preg_match('/^(?:untuk |for )?(\d{1,2})$/', trim($q), $m)) {
            $count = (int) $m[1];
        }
        if ($count !== null && ($count < 1 || $count > 50)) {
            return ['invalid_count', $previous];
        }
        $features = [];
        foreach (['private_pool' => 'pool|kolam', 'wifi' => 'wi-?fi|internet', 'kitchen' => 'dapur|kitchen', 'parking' => 'parkir|parking', 'breakfast' => 'sarapan|breakfast', 'garden' => 'taman|garden', 'ac' => 'ac|air conditioning', 'workspace' => 'workspace|ruang kerja'] as $code => $pattern) {
            if (preg_match('/\b('.$pattern.')\b/u', $q)) {
                $features[] = $code;
            }
        }
        $range = [];
        $months = 'januari|februari|maret|april|mei|juni|juli|agustus|september|oktober|november|desember|january|february|march|april|may|june|july|august|september|october|november|december';
        if (preg_match_all('/\b\d{4}-\d\d-\d\d\b/', $q, $m)) {
            $range = $m[0];
        } elseif (preg_match('/\b(\d{1,2})\s*(?:sampai|hingga|s\/?d|to|[-–—])\s*(\d{1,2})\s+('.$months.')\s+(\d{4})\b/u', $q, $m)) {
            $month = array_search($m[3], explode('|', $months), true) % 12 + 1;
            foreach ([$m[1], $m[2]] as $day) {
                $range[] = sprintf('%04d-%02d-%02d', $m[4], $month, $day);
            }
        } elseif (preg_match('/\b('.$months.'|besok|tomorrow|today|hari ini|next week|minggu depan)\b|\d\s*[-–]\s*\d/u', $q)) {
            return ['invalid_dates', array_diff_key($previous, ['dates' => 1])];
        }
        if (preg_match('/\b(tersedia|available)\b/u', $q) && preg_match('/villa|vila|unit|kamar|room/u', $q)) {
            $q .= ' availability';
        }
        if (! $range && ! $features && $count === null && preg_match('/\b(apa (?:saja|aja|sja) (?:yang )?ada|ada apa (?:saja|aja)|(?:info(?:rmasi)?|infromasi|informsi|gambaran|detail|ceritakan|deskripsi|tentang)\b.{0,35}\b(?:villa|vila|unit)|fasilitas(?:nya)?|amenities|overview|tell me (?:more )?about|what (?:does .+ offer|is included)|(?:villa|property) (?:info|details)|kapasitas|capacity)\b/u', $q)) {
            return ['overview', $previous];
        }
        if (! $range && ! $features && $count === null && ! preg_match('/harga|tarif|berapa malam|ketersediaan|cari vila|kosong|price|rates?|availability/u', $q)) {
            return ['faq', $previous];
        }
        $state = $previous;
        if ($count !== null) {
            $state['guests'] = $count;
        }
        if ($features) {
            $state['features'] = $features;
        }
        if ($range) {
            $state['dates'] = $range;
        }

        return ['search', $state];
    }

    public static function sleepingTopic(string $text): ?string
    {
        return match (true) {
            (bool) preg_match('/\b(?:kasur|ranjang|tempat\s+tidur|beds?|mattress(?:es)?)(?:nya)?\b/iu', $text) => 'beds',
            (bool) preg_match('/\b(?:kamar\s+tidur|bedrooms?)(?:nya)?\b/iu', $text) => 'bedrooms',
            default => null,
        };
    }

    public static function outsideItems(string $text): array
    {
        if (! preg_match('/\b(?:luar|sendiri|(?:mem)?bawa|dibawa|outside|own|bring)\b/iu', $text)) {
            return [];
        }
        $items = [];
        if (preg_match('/\b(?:makanann?|maknan|food|meals?)\b/iu', $text)) {
            $items[] = 'food';
        }
        if (preg_match('/\b(?:minuman|drinks?|beverages?)\b/iu', $text)) {
            $items[] = 'drink';
        }

        return $items;
    }
}
