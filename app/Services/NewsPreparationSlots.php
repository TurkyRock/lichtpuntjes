<?php

namespace App\Services;

use App\Models\Article;
use Illuminate\Support\Facades\Cache;

final class NewsPreparationSlots
{
    public const LIMIT = 3;

    // A restart, cache flush, category change or retry must not free a place.
    // Once the story is fully prepared, hourly publication is a separate queue.
    public function active(array $ready): array
    {
        Article::whereNotNull('news_preparation_slot')
            ->where(function ($done) use ($ready) {
                $done->whereNotNull('hidden_at')
                    ->orWhereNotIn('status', ['pending', 'error', 'news_ready'])
                    ->orWhere(fn($q) => $q->where('status', 'news_ready')->whereIn('id', $ready))
                    ->orWhere(fn($q) => $q->whereIn('status', ['pending','error'])
                        ->whereNull('news_first_approved_at')->where('attempts', '>=', 3)
                        ->where(fn($reason) => $reason->whereNull('reason')->orWhere(fn($r) => $r
                            ->where('reason','not like',NewsImporter::TEXT_REPAIR_PREFIX.'%')
                            ->where('reason','not like','AI-formaatfout:%')))
                        ->whereNotIn('category', $this->runningCategories()));
            })->toBase()->update(['news_preparation_slot'=>null]);

        return Article::whereNotNull('news_preparation_slot')->pluck('id','news_preparation_slot')->all();
    }

    private function runningCategories(): array
    {
        return array_filter(NewsCategoryBalance::CATEGORIES, fn($category) => Cache::has('news-working:'.$category));
    }

    public function enter(Article $article, string $category, array $ready): bool
    {
        return (bool) Cache::lock('news-preparation-admission', 10)->block(3, function () use ($article, $category, $ready) {
            $active = $this->active($ready);
            if (!in_array($article->id, $active, true)) {
                $free = self::LIMIT - count($active);
                if ($free <= 0) return false;
                // Reserve room for runnable follow-up work even if another category runs first.
                if (!$article->news_first_approved_at && $article->status !== 'news_ready') {
                    $priority = app(DailyNewsStock::class)->sourceWindow(
                        Article::where('origin', 'news')->whereNull('hidden_at')
                    )->whereIn('category', NewsCategoryBalance::CATEGORIES)
                        ->whereNotIn('id', array_merge($ready, $active))
                        ->where(fn($q) => $q->where('status', 'news_ready')
                            ->orWhere(fn($q) => $q->whereIn('status', ['pending','error'])->whereNotNull('news_first_approved_at')));
                    foreach ($priority->select('id')->cursor() as $candidate) {
                        if (!Cache::has('news-reserve-deferred:'.$candidate->id) && --$free <= 0) return false;
                    }
                }
                $slot = min(array_diff(range(1, self::LIMIT), array_keys($active)));
                if (!Article::whereKey($article->id)->whereNull('news_preparation_slot')
                    ->whereNull('hidden_at')->where('status',$article->status)
                    ->toBase()->update(['news_preparation_slot'=>$slot])) return false;
            }
            Cache::put('news-working:'.$category, $article->id, now()->addMinutes(15));
            return true;
        });
    }

    public function leave(string $category): void
    {
        Cache::forget('news-working:'.$category);
    }
}
