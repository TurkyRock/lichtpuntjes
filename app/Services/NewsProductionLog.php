<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class NewsProductionLog
{
    public function record(string $event, array $details): void
    {
        $at = now('Europe/Amsterdam');
        $entry = ['time' => $at->toIso8601String(), 'event' => $event] + $details;
        $write = function () use ($at, $entry): void {
            try {
                $line = json_encode($entry, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
                if (file_put_contents($this->path($at->toDateString()), $line.PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
                    Log::warning('Nieuwsdaglog kon niet worden geschreven.');
                }
            } catch (\Exception) {
                Log::warning('Nieuwsdaglog kon niet worden geschreven.');
            }
        };
        if (DB::transactionLevel() > 0) {
            DB::afterCommit($write);
        } else {
            $write();
        }
    }

    public function suitableByCategory(string $date): array
    {
        $start = \Carbon\CarbonImmutable::parse($date, 'Europe/Amsterdam')->startOfDay();
        return DB::table('articles')
            ->where('news_first_approved_at', '>=', $start->utc())
            ->where('news_first_approved_at', '<', $start->addDay()->utc())
            ->groupBy('news_first_approved_category')
            ->selectRaw('news_first_approved_category, COUNT(*) AS total')
            ->pluck('total', 'news_first_approved_category')->map(fn ($total) => (int) $total)->all();
    }

    public function path(string $date): string
    {
        return storage_path('logs/news-production-'.$date.'.jsonl');
    }
}
