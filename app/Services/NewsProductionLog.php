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
        $path = $this->path($date);
        if (!is_file($path)) return [];

        $articles = [];
        foreach (new \SplFileObject($path) as $line) {
            $entry = json_decode($line, true);
            if (($entry['event'] ?? null) === 'inhoudelijk_geschikt'
                && isset($entry['article_id'], $entry['category'])) {
                $articles[$entry['article_id']] = $entry['category'];
            }
        }
        return array_count_values($articles);
    }

    public function path(string $date): string
    {
        return storage_path('logs/news-production-'.$date.'.jsonl');
    }
}
