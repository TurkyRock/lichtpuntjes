<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Services\AiAvailability;
use App\Services\{ArticleImageRejected, ArticlePhotoFinder, GeminiTemporaryException, ImageBudgetException, ImagePendingException, LichtpuntIllustrationPrompt, LocalAiPending, NewsCategoryBalance, NewsDataRateLimitException, NewsImporter};
use App\Services\Maintenance\StorageUsage;
use App\Services\NewsFeeds\{Pool, Rights};
use App\Support\NewsImportWindow;
use App\Support\StorySeo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Cache, Log};

class PrepareNewsReserve extends Command
{
    protected $signature = 'news:reserve {--category= : Bereid alleen deze nieuwscategorie voor} {--status : Toon alleen de publicatieklare voorraad} {--retry-stalled : Geef wachtende artikelen op de poginglimiet nog één poging}';
    protected $description = 'Zet gecontroleerd nieuws met beeld privé klaar per categorie';

    public function handle(NewsImporter $importer, ArticlePhotoFinder $photos, Pool $pool, Rights $rights): int
    {
        $category = $this->option('category');
        if ($category !== null && !in_array($category, NewsCategoryBalance::CATEGORIES, true)) return self::INVALID;
        $daily=(bool)config('news_stock.enabled');
        $dailyStock=app(\App\Services\DailyNewsStock::class);
        $target = $daily?(int)config('news_stock.per_category',10):(int)config('news_hourly.reserve_per_category',2);
        if ($this->option('status')) {
            $stock = $this->stock($photos,$rights);
            foreach (NewsCategoryBalance::CATEGORIES as $category) {
                $articles=$stock->get($category,collect());
                $count=$daily?$dailyStock->mixedCount($articles):$articles->count();
                $this->line(StorySeo::CATEGORIES[$category][0].': '.$count.'/'.$target.' publicatieklaar.'
                    .($daily?' '.count($dailyStock->sourceCounts($articles)).' bronnen.':''));
            }
            return self::SUCCESS;
        }
        if ($this->option('retry-stalled')) return $this->retryStalled($category);
        if (!$target || (!$daily && !NewsImportWindow::isOpen())) return self::SUCCESS;
        if (!app(StorageUsage::class)->importsAllowed()) {
            $this->warn('Nieuwsvoorraad gepauzeerd: opslaglimiet. Zie /beheer/opslag.');
            return self::SUCCESS;
        }
        $lock = new \App\Services\NewsImportLock(900, $category);
        if (!$lock->get()) return self::SUCCESS;

        try {
            $stock = $this->stock($photos,$rights);
            // Leave time for the next scheduled run.
            $deadline = microtime(true) + 40;
            $availability = app(AiAvailability::class);
            $textAvailable = $availability->newsTextRetryAt() === null;
            $categories = $category === null ? NewsCategoryBalance::CATEGORIES : [$category];
            usort($categories, fn ($left, $right) => ($stock->get($left)?->count()??0) <=> ($stock->get($right)?->count()??0));
            foreach ($categories as $category) {
                if (microtime(true)>=$deadline || (!$daily && !NewsImportWindow::isOpen())) break;
                if($daily)$dailyStock->importLegacy($category);
                $categoryTarget=$daily?$dailyStock->remaining($category):$target;
                $prepared = $stock->get($category);
                $preparedCount=$daily?$dailyStock->mixedCount($prepared??collect()):($prepared?->count()??0);
                if ($preparedCount>=$categoryTarget) continue;
                $fullSources=$daily?array_keys(array_filter($dailyStock->sourceCounts($prepared??collect()),fn($count)=>$count>=6)):[];

                $article = $this->candidates()->where('category',$category)
                    ->whereNotIn('id',$prepared?->modelKeys()??[])
                    ->when($fullSources,fn($query)=>$query->whereNotIn('source_attribution->source_key',$fullSources))
                    ->where(fn($query)=>$query->where('status','news_ready')->orWhere(fn($pending)=>$pending
                        ->whereIn('status',['pending','error'])->where('attempts','<',3)))
                    ->orderByRaw("CASE WHEN status = 'news_ready' THEN 0 ELSE 1 END")
                    ->latest('published_at')->latest('id')->limit(10)->get()
                    ->first(fn(Article $candidate)=>!Cache::has('news-reserve-deferred:'.$candidate->id));
                try {
                    if (!$article && $textAvailable && config('news-feeds.enabled')) $article = ($fullSources?$pool->select(null,$category,$fullSources):$pool->select(null,$category));
                    if (!$article && $daily && $textAvailable && config('news.newsdata_key') && !NewsImporter::newsDataRetryAt()) {
                        $key='news-stock-source:'.$category;
                        $article=Cache::lock('news-stock-newsdata-request',90)->get(function () use ($key,$category,$importer) {
                            if (NewsImporter::newsDataRetryAt() || !Cache::add($key.':poll',true,now()->addMinutes(5))) return null;
                            $page=$importer->fetchPage(Cache::get($key),$category);
                            Cache::put($key,$page['next']??null,now()->addHours(2));
                            return Article::whereIn('id',$page['created'])->where('category',$category)->first();
                        }) ?: null;
                    }
                    if (!$article) continue;
                    if (!$rights->permitted($article)) {
                        $article->update(['status'=>'draft','reason'=>'Bronrechten niet vastgesteld voor de nieuwsvoorraad.']);
                        continue;
                    }
                    if ($article->status!=='news_ready') {
                        if (!$textAvailable) continue;
                        $importer->assess($article,true,'news_ready');
                        $article->refresh();
                    }
                    if ($article->status!=='news_ready' || !StorySeo::readable($article)) continue;
                    if($daily && !app(\App\Services\NewsTextAudit::class)->checkStored($article))continue;
                    if (($article->photo['requested_style']??null)!==LichtpuntIllustrationPrompt::PHOTO_STYLE) {
                        $article->update(['photo'=>array_merge($article->photo??[],['requested_style'=>LichtpuntIllustrationPrompt::PHOTO_STYLE])]);
                    }
                    if ($photos->attach($article) && $photos->current($article->refresh())) {
                        $this->line('#'.$article->id.' publicatieklaar in '.StorySeo::CATEGORIES[$article->category][0].'.');
                    }
                } catch (NewsDataRateLimitException $error) {
                    $this->line('NewsData gepauzeerd tot '.$error->retryAt->timezone(config('news_stock.timezone'))->format('d-m H:i').'. Andere bronnen blijven actief.');
                } catch (ImagePendingException|LocalAiPending) {
                    if ($daily && $article) Cache::put('news-reserve-deferred:'.$article->id,true,now()->addMinutes(2));
                    continue;
                } catch (GeminiTemporaryException $error) {
                    $retry = $availability->deferNewsText($error);
                    $this->warn('Gemini tijdelijk niet beschikbaar voor de voorraad. Nieuwe tekstpoging vanaf '.$retry->timezone('Europe/Amsterdam')->format('d-m H:i').'.');
                    $textAvailable = false;
                } catch (ImageBudgetException $error) {
                    $this->warn($error->getMessage());
                    break;
                } catch (ArticleImageRejected) {
                    $article->update(['status'=>'draft','reason'=>'Beeldcontrole afgekeurd bij voorbereiding voor de nieuwsvoorraad.']);
                } catch (\Exception $error) {
                    $message = $error->getMessage();
                    $reason = match (true) {
                        str_starts_with($message, 'AI-formaatfout:') => 'ai_response_validation',
                        $message === 'Vertaling ontbreekt.' => 'missing_translation',
                        $message === 'Lokaal antwoord heeft een ongeldig formaat.' => 'local_response_schema',
                        str_starts_with($message, 'Lokale AI-opdracht mislukt') => 'local_job_failed',
                        (bool) preg_match('/^Gemini HTTP \d{3}\.$/D', $message) => $message,
                        in_array($message, ['GEMINI_API_KEY ontbreekt.', 'Ongeldige modelnaam.', 'Gemini gaf geen complete samenvatting.', 'Gemini gaf ongeldige JSON.', 'Gemini gaf geen object.'], true) => $message,
                        default => 'unexpected',
                    };
                    Log::warning('News reserve preparation deferred', [
                        'article_id' => $article?->id,
                        'attempts' => $article?->attempts,
                        'exception' => get_class($error),
                        'reason' => $reason,
                        'location' => basename($error->getFile()).':'.$error->getLine(),
                    ]);
                    if ($article) Cache::put('news-reserve-deferred:'.$article->id,true,now()->addMinutes(15));
                }
            }
        } finally {
            $lock->release();
        }
        return self::SUCCESS;
    }

    private function retryStalled(?string $category): int
    {
        $lock = new \App\Services\NewsImportLock(900, $category);
        if (!$lock->get()) {
            $this->warn('De nieuwsvoorraad wordt nu voorbereid. Probeer het opnieuw nadat die ronde klaar is.');
            return self::FAILURE;
        }

        try {
            $restored = $this->candidates()->where('status','pending')->where('attempts',3)
                ->when($category !== null, fn ($query) => $query->where('category',$category))
                ->update(['attempts'=>2]);
            $this->info($restored.' wachtende artikelen krijgen bij de volgende serverronde nog één poging.');
            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    private function candidates()
    {
        $query=Article::where('origin','news')->whereNull('hidden_at');
        return config('news_stock.enabled')?app(\App\Services\DailyNewsStock::class)->sourceWindow($query):$query->whereBetween('published_at',[now()->subDays(30),now()]);
    }

    private function stock(ArticlePhotoFinder $photos, Rights $rights)
    {
        if(config('news_stock.enabled'))return app(\App\Services\DailyNewsStock::class)->ready()->groupBy('category');
        return $this->candidates()->where('status','news_ready')
            ->where('photo->style',LichtpuntIllustrationPrompt::PHOTO_STYLE)->get()
            ->filter(fn(Article $article)=>StorySeo::readable($article) && $rights->permitted($article) && $photos->current($article))
            ->groupBy('category');
    }
}
