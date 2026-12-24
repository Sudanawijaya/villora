<?php

namespace App\Domain\Concierge;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class Answer
{
    public static function select(string $intent, string $language, array $sources, array $terms): array
    {
        $start = hrtime(true);
        $model = 'local';
        $reason = 'disabled';
        $tokens = 0;
        $selected = $sources[0] ?? null;
        $excerpt = $selected['text'] ?? null;
        if (config('concierge.token') && $sources) {
            try {
                $reason = 'service';
                $response = Http::asJson()->withToken(config('concierge.token'))->withoutRedirecting()->connectTimeout(1)->timeout(8)->post(config('concierge.url').'/answer', compact('language', 'intent', 'terms', 'sources'))->throw()->json();
                $reason = 'invalid_source';
                $candidate = collect($sources)->firstWhere('id', $response['source_id'] ?? '');
                $quote = $response['excerpt'] ?? null;
                if ($candidate && is_string($quote) && in_array($quote, preg_split('/\R/u', $candidate['text']), true) && trim($quote) !== '' && in_array($response['model'] ?? '', ['simulator', 'gemini'], true)) {
                    $selected = $candidate;
                    $excerpt = $response['model'] === 'simulator' ? $candidate['text'] : $quote;
                    $model = $response['model'];
                    $tokens = (int) ($response['tokens'] ?? 0);
                    $reason = null;
                }
            } catch (\Throwable) {
                $reason = 'service';
            }
        }
        Log::info('concierge.answer', ['ms' => (int) ((hrtime(true) - $start) / 1e6), 'model' => $model, 'prompt' => 'extract-v1', 'tokens' => $tokens, 'source' => $selected['id'] ?? null, 'fallback' => $reason]);

        return ['model' => $model, 'source' => $selected, 'excerpt' => $excerpt];
    }
}
