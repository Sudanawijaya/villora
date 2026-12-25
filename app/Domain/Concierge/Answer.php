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
        $version = null;
        $reason = 'disabled';
        $tokens = 0;
        $selected = $sources[0] ?? null;
        $excerpt = $selected['text'] ?? null;
        if (config('concierge.token') && $sources) {
            try {
                $reason = 'service';
                $response = Http::asJson()->withToken(config('concierge.token'))->withoutRedirecting()->connectTimeout(1)->timeout(8)->post(config('concierge.url').'/answer', compact('language', 'intent', 'terms', 'sources'));
                if ($response->successful()) {
                    $body = $response->json();
                    $reason = 'invalid_source';
                    $candidate = collect($sources)->firstWhere('id', $body['source_id'] ?? '');
                    $quote = $body['excerpt'] ?? null;
                    if ($candidate && is_string($quote) && in_array($quote, preg_split('/\R/u', $candidate['text']), true) && trim($quote) !== '' && in_array($body['model'] ?? '', ['simulator', 'gemini'], true)) {
                        $selected = $candidate;
                        $excerpt = $body['model'] === 'simulator' ? $candidate['text'] : $quote;
                        $model = $body['model'];
                        $reported = $body['model_version'] ?? null;
                        if ($model === 'gemini' && is_string($reported) && preg_match('/^gemini-[a-zA-Z0-9.-]{1,80}$/D', $reported)) {
                            $version = $reported;
                        }
                        $tokens = max(0, (int) ($body['tokens'] ?? 0));
                        $reason = null;
                    }
                } elseif ($response->status() === 503) {
                    $code = $response->json('detail.code');
                    if (in_array($code, ['configuration', 'credential', 'model_request', 'quota', 'timeout', 'unavailable', 'incomplete', 'invalid_source', 'invalid_response'], true)) {
                        $reason = $code;
                    }
                }
            } catch (\Throwable) {
                $reason = 'service';
            }
        }
        Log::info('concierge.answer', ['ms' => (int) ((hrtime(true) - $start) / 1e6), 'model' => $model, 'model_version' => $version, 'prompt' => 'extract-v1', 'tokens' => $tokens, 'source' => $selected['id'] ?? null, 'fallback' => $reason]);

        return ['model' => $model, 'model_version' => $version, 'fallback' => $reason === 'disabled' ? null : $reason, 'source' => $selected, 'excerpt' => $excerpt];
    }
}
