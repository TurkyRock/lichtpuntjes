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
    protected $signature = 'news:reserve {--repair-approved : Hervat alleen inhoudelijk goedgekeurd nieuws} {--category= : Bereid alleen deze nieuwscategorie voor} {--status : Toon alleen de publicatieklare voorraad} {--refill : Vul tekorten aan tijdens de publicatie-uren} {--retry-open : Laat wachtende en technisch afgekeurde nieuwsartikelen opnieuw beoordelen} {--retry-stalled : Geef wachtende artikelen op de poginglimiet nog één poging} {--retry-layout : Herbeoordeel nieuws met te veel alinea’s of ontbrekende tussenkopjes} {--article= : Beperk de herstelactie tot dit artikelnummer} {--retry-negative-since= : Bied afgevallen nieuws opnieuw aan vanaf JJJJ-MM-DD UU:MM Nederlandse tijd} {--retry-night= : Herbeoordeel nieuws gevonden van 22:00 tot 07:00 op deze ochtenddatum}';
    protected $description = 'Zet gecontroleerd nieuws met beeld privé klaar per categorie';

    public function handle(NewsImporter $importer, ArticlePhotoFinder $photos, Pool $pool, Rights $rights): int
    {
        $category = $this->option('category');
        if ($category !== null && !in_array($category, NewsCategoryBalance::CATEGORIES, true)) return self::INVALID;
        $daily=(bool)config('news_stock.enabled');
        $dailyStock=app(\App\Services\DailyNewsStock::class);
        $target = $daily?(int)config('news_stock.per_category',10):(int)config('news_hourly.reserve_per_category',2);
        if ($this->option('status')) {
            if ($daily) {
                $snapshot=$dailyStock->snapshot();
                $this->info('Voorraad voor '.$snapshot['preparation_date']);
                foreach($snapshot['categories'] as $name=>$counts){
                    $ready=$counts['ready_by_geography'];
                    $needed=$counts['needed_for_preparation'];
                    if (isset($needed['any'])) {
                        $this->line('Games: klaar '.$counts['ready'].'. Nog nodig: '.$needed['any'].' ongeacht land.');
                        continue;
                    }
                    $this->line(StorySeo::CATEGORIES[$name][0].': klaar '.$ready['national'].' nationaal en '.$ready['international']
                        .' internationaal. Nog nodig: '.$needed['national'].' nationaal en '.$needed['international'].' internationaal.');
                }
                return self::SUCCESS;
            }
            $stock = $this->stock($photos,$rights);
            foreach (NewsCategoryBalance::CATEGORIES as $category) {
                $articles=$stock->get($category,collect());
                $this->line(StorySeo::CATEGORIES[$category][0].': '.$articles->count().'/'.$target.' publicatieklaar.');
            }
            return self::SUCCESS;
        }
        if ($this->option('retry-open') || $this->option('retry-stalled') || $this->option('retry-layout') || $this->option('retry-negative-since') !== null || $this->option('retry-night') !== null) return $this->retryStalled($category);
        $articleId=$this->option('article');
        if ($articleId!==null) {
            if (!ctype_digit($articleId) || (int)$articleId<1) return self::INVALID;
            $candidate=$this->candidates()->find((int)$articleId);
            if (!$candidate || !in_array($candidate->category,NewsCategoryBalance::CATEGORIES,true)
                || ($category!==null && $candidate->category!==$category)) return self::INVALID;
            $category=$candidate->category;
        }
        $repairOnly = (bool)$this->option('repair-approved');
        if ($repairOnly && !$daily) return self::SUCCESS;
        if ($daily && !$repairOnly) {
            $hours=config($this->option('refill')?'news_stock.publication_hours':'news_stock.preparation_hours');
            if (!in_array(now(config('news_stock.timezone'))->hour,$hours,true)) return self::SUCCESS;
        } elseif (!$daily && $this->option('refill')) {
            return self::SUCCESS;
        }
        if (!$target || (!$daily && !NewsImportWindow::isOpen())) return self::SUCCESS;
        if ($daily && $category!==null && $articleId===null) {
            Cache::put('news-reserve-seen:'.$category,now()->timestamp,now()->addDay());
        }
        if (!app(StorageUsage::class)->importsAllowed()) {
            $this->warn('Nieuwsvoorraad gepauzeerd: opslaglimiet. Zie /beheer/opslag.');
            return self::SUCCESS;
        }
        $lock = new \App\Services\NewsImportLock(900, $category);
        if (!$lock->get()) return self::SUCCESS;

        try {
            $stock = $this->stock($photos,$rights,$category);
            // Leave time for the next scheduled run.
            $deadline = microtime(true) + 40;
            $availability = app(AiAvailability::class);
            $textAvailable = $availability->newsTextRetryAt() === null;
            $suitable = $daily ? app(\App\Services\NewsProductionLog::class)->suitableByCategory($dailyStock->day()) : [];
            $categories = $category === null ? NewsCategoryBalance::CATEGORIES : [$category];
            usort($categories, fn ($left, $right) => ($stock->get($left)?->count()??0) <=> ($stock->get($right)?->count()??0));
            foreach ($categories as $category) {
                if (microtime(true)>=$deadline || (!$daily && !NewsImportWindow::isOpen())) break;
                if($daily)$dailyStock->importLegacy($category);
                $prepared = $stock->get($category);
                $preferredGeography=null;
                $missing=[];
                $finishApprovedOnly=false;
                if ($daily) {
                    $needsAssessment = ($suitable[$category] ?? 0) < (int) config('news_stock.suitable_per_category', 20);
                    $missing=$dailyStock->remainingByGeography($category,$dailyStock->preparationDay());
                    foreach($missing as $geography=>$amount) {
                        $missing[$geography]=$amount-($prepared??collect())->filter(fn(Article $a)=>$geography==='any' || $dailyStock->geography($a)===$geography)->count();
                    }
                    arsort($missing);
                    $finishApprovedOnly = reset($missing)<=0 && !$needsAssessment && $articleId===null;
                    if (reset($missing)>0 && !isset($missing['any'])) $preferredGeography=array_key_first($missing);
                } elseif (($prepared?->count()??0)>=$target) continue;
                $fullSources=$daily && $category!=='games'?array_keys(array_filter($dailyStock->sourceCounts($prepared??collect()),fn($count)=>$count>=7)):[];
                $onlyNeededGeography=$preferredGeography!==null && $articleId===null && min($missing)<=0;
                $waitKey='news-reserve-waiting:'.$category;
                $waiting=$daily?Cache::get($waitKey,[]):[];
                $resume=$skip=[];
                if ($waiting && $articleId===null) {
                    // Track just IDs under the existing category lock. The importer still validates
                    // the source, request fingerprint and all checks before using a result.
                    $jobs=\App\Models\LocalAiJob::whereIn('id',array_column($waiting,'job'))
                        ->where('expires_at','>',now())->pluck('status','id');
                    foreach ($waiting as $id=>$item) {
                        $status=$jobs->get($item['job']);
                        if (!$status || $item['until']<=now()->timestamp) {
                            unset($waiting[$id]);
                        } elseif (in_array($status,['queued','processing'],true)) {
                            $skip[]=$id;
                        } else {
                            $resume[]=$id;
                        }
                    }
                }

                // Leave room for other categories on the shared laptop.
                $busy=count($skip)>=3;
                // Give new stories time on the same laptop while retaining regular repair turns.
                $preferNew = !$repairOnly && $daily && $needsAssessment && !$busy && $articleId === null
                    && $textAvailable && now()->minute % 2 === 0;
                $article = $this->candidates()->where('category',$category)
                    ->when($repairOnly,fn($query)=>$query->whereNotNull('news_first_approved_at')->whereIn('status',['pending','error']))
                    ->when($finishApprovedOnly,fn($query)=>$query->whereNotNull('news_first_approved_at'))
                    ->when($busy,fn($query)=>$query->whereIn('id',$resume))
                    ->when($articleId!==null,fn($query)=>$query->whereKey((int)$articleId))
                    ->whereNotIn('id',$prepared?->modelKeys()??[])
                    ->whereNotIn('id',$skip)
                    ->when($fullSources,fn($query)=>$query->where(fn($sources)=>$sources
                        ->whereNotIn('source_attribution->source_key',$fullSources)->orWhereNotNull('news_first_approved_at')))
                    ->when($onlyNeededGeography, fn ($query) => $query->where(function ($geo) use ($preferredGeography) {
                        $geo->whereNotNull('news_first_approved_at');
                        if ($preferredGeography === 'international') {
                            $geo->orWhere('story_country', '!=', 'NL')->orWhereNull('story_country');
                        } else {
                            $geo->orWhere('story_country', 'NL')->orWhere(fn ($unchecked) => $unchecked
                                ->where('status', '!=', 'news_ready')
                                ->where(fn ($country) => $country->whereNull('story_country')->orWhere('story_country', '')));
                        }
                    }))
                    ->where(fn($query)=>$query->where('status','news_ready')->orWhere(fn($pending)=>$pending
                        ->whereIn('status',['pending','error'])->where(fn($attempts)=>$attempts
                            ->where('attempts','<',3)->orWhereNotNull('news_first_approved_at')))
                        ->orWhere(fn($repair)=>$repair->where('status','error')->where('reason','like',NewsImporter::TEXT_REPAIR_PREFIX.'%'))
                        ->orWhere(fn($old)=>$old->where('status','rejected')->where('reason','like',NewsImporter::FINAL_EDIT_REJECTION_PREFIX.'%'))
                        ->orWhere(fn($old)=>$old->where('status','pending')->where('reason','like','AI-formaatfout:%')))
                    ->when($resume,fn($query)=>$query->orderByRaw('CASE WHEN id IN ('.implode(',',array_fill(0,count($resume),'?')).') THEN 0 ELSE 1 END',$resume))
                    ->orderByRaw("CASE WHEN status = 'news_ready' THEN 0 ELSE 1 END")
                    ->when($preferNew, fn ($query) => $query->orderByRaw(
                        "CASE WHEN status = 'pending' AND news_first_approved_at IS NULL THEN 0 ELSE 1 END"
                    ))
                    ->when($daily && !$preferNew && $articleId===null, fn ($query) => $query
                        ->orderByRaw('CASE WHEN news_first_approved_at IS NULL THEN 1 ELSE 0 END')
                        // Rotate repair turns so a single repeatedly failing article cannot monopolise its category.
                        ->when($repairOnly,fn($q)=>$q->orderBy('updated_at'))
                        ->orderBy('news_first_approved_at'))
                    ->when($preferredGeography!==null && $articleId===null,fn($query)=>$query->orderByRaw(
                        "CASE WHEN story_country IS NULL OR story_country = '' THEN 1 WHEN story_country ".($preferredGeography==='national'?'=':'<>')." ? THEN 0 ELSE 2 END",
                        ['NL']))
                    ->when($articleId===null,fn($query)=>\App\Services\NewsEditorialQuality::prioritizeSourceTitles($query))
                    ->latest('published_at')->latest('id')->cursor()
                    ->first(fn(Article $candidate)=>!Cache::has('news-reserve-deferred:'.$candidate->id));
                if (($busy || $finishApprovedOnly || $repairOnly) && !$article) continue;
                if ($article && isset($waiting[$article->id])) {
                    unset($waiting[$article->id]);
                    Cache::put($waitKey,$waiting,now()->addHour());
                }
                try {
                    if ($preferNew && $article?->status === 'error'
                        && !in_array($article->id, $resume, true) && config('news-feeds.enabled')) {
                        $article = $pool->select(null, $category, $fullSources, $preferredGeography) ?? $article;
                    }
                    if ($articleId===null && !$article && $textAvailable && config('news-feeds.enabled')) $article = $daily
                        ? $pool->select(null,$category,$fullSources,$preferredGeography) : $pool->select(null,$category);
                    if ($articleId===null && !$article && $daily && $textAvailable && config('news.newsdata_key') && !NewsImporter::newsDataRetryAt()) {
                        $key='news-stock-source:'.$category;
                        $article=Cache::lock('news-stock-newsdata-request',90)->get(function () use ($key,$category,$importer) {
                            if (NewsImporter::newsDataRetryAt() || !Cache::add($key.':poll',true,now()->addMinutes(5))) return null;
                            $page=$importer->fetchPage(Cache::get($key),$category);
                            Cache::put($key,$page['next']??null,now()->addHours(2));
                            return Article::whereIn('id',$page['created'])->where('category',$category)->first();
                        }) ?: null;
                    }
                    if ($daily && $articleId===null) {
                        $emptyKey='news-reserve-empty:'.$category;
                        if ($article || !$textAvailable || $skip) Cache::forget($emptyKey);
                        else {
                            $empty=Cache::get($emptyKey);
                            Cache::put($emptyKey,$empty??now()->timestamp,now()->addMinutes(4));
                        }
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
                    if ($article->status!=='news_ready') continue;
                    if($daily && !app(\App\Services\NewsTextAudit::class)->checkStored($article))continue;
                    if (!StorySeo::readable($article)) continue;
                    if (($article->photo['requested_style']??null)!==LichtpuntIllustrationPrompt::PHOTO_STYLE) {
                        $article->update(['photo'=>array_merge($article->photo??[],['requested_style'=>LichtpuntIllustrationPrompt::PHOTO_STYLE])]);
                    }
                    if ($photos->attach($article) && $photos->current($article->refresh())) {
                        $this->line('#'.$article->id.' publicatieklaar in '.StorySeo::CATEGORIES[$article->category][0].'.');
                    }
                } catch (NewsDataRateLimitException $error) {
                    $this->line('NewsData gepauzeerd tot '.$error->retryAt->timezone(config('news_stock.timezone'))->format('d-m H:i').'. Andere bronnen blijven actief.');
                } catch (ImagePendingException|LocalAiPending $pending) {
                    if ($daily && $article && $pending instanceof LocalAiPending && $pending->jobId) {
                        $waiting[$article->id]=['job'=>$pending->jobId,'until'=>now()->addMinutes(30)->timestamp];
                        Cache::put($waitKey,$waiting,now()->addHour());
                    } elseif ($daily && $article) {
                        Cache::put('news-reserve-deferred:'.$article->id,true,now()->addMinutes(2));
                    }
                    continue;
                } catch (GeminiTemporaryException $error) {
                    $retry = $availability->deferNewsText($error);
                    $this->warn((config('openai.enabled')?'OpenAI':'Gemini').' tijdelijk niet beschikbaar voor de voorraad. Nieuwe tekstpoging vanaf '.$retry->timezone('Europe/Amsterdam')->format('d-m H:i').'.');
                    $textAvailable = false;
                } catch (ImageBudgetException $error) {
                    $this->warn($error->getMessage());
                    break;
                } catch (ArticleImageRejected) {
                    $article->update(['status'=>'draft','reason'=>'Beeldcontrole afgekeurd bij voorbereiding voor de nieuwsvoorraad.']);
                } catch (\Throwable $error) {
                    $message = $error->getMessage();
                    $reason = match (true) {
                        str_starts_with($message, 'AI-formaatfout:') => 'ai_response_validation',
                        $message === 'Vertaling ontbreekt.' => 'missing_translation',
                        $message === 'Lokaal antwoord heeft een ongeldig formaat.' => 'local_response_schema',
                        str_starts_with($message, 'Lokale AI-opdracht mislukt'), str_starts_with($message, 'OpenAI gaf geen bruikbaar'), $message==='OpenAI leverde geen volledig antwoord.' => 'local_job_failed',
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
                    if ($article) {
                        // Never re-save dirty attributes from the failed write when recording the failure.
                        $article->refresh();
                        if ($reason==='ai_response_validation' || $reason==='local_job_failed' || $article->news_first_approved_at) {
                            $detail=$reason==='unexpected'
                                ? 'Technische fout tijdens de verwerking ('.basename($error->getFile()).':'.$error->getLine().').'
                                : ($reason==='ai_response_validation' || $reason==='local_job_failed' ? $message : $reason);
                            $article->update(['status'=>'error','reason'=>NewsImporter::TEXT_REPAIR_PREFIX.mb_substr($detail,0,240)]);
                        } elseif ($article->status==='pending' && $article->attempts>=3) {
                            $detail=$reason==='ai_response_validation' || $reason==='local_job_failed' ? $message : $reason;
                            $article->update(['reason'=>mb_substr($detail,0,300)]);
                        }
                        Cache::put('news-reserve-deferred:'.$article->id,true,now()->addMinutes(15));
                    }
                }
            }
        } finally {
            $lock->release();
        }
        return self::SUCCESS;
    }

    private function retryStalled(?string $category): int
    {
        $articleId=$this->option('article');
        if ($articleId!==null && (!ctype_digit($articleId) || (int)$articleId<1)) {
            $this->error('Gebruik een geldig artikelnummer.');
            return self::INVALID;
        }
        $since = $this->option('retry-negative-since');
        $night = $this->option('retry-night');
        $nightWindow = null;
        if ($night !== null) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $night, new \DateTimeZone('Europe/Amsterdam'));
            if (!$date || $date->format('Y-m-d') !== $night || $date->setTime(7, 0) > now()) {
                $this->error('Vul de ochtenddatum van een afgeronde nacht in als JJJJ-MM-DD.');
                return self::INVALID;
            }
            $zone = new \DateTimeZone(config('app.timezone'));
            $nightWindow = [$date->modify('-1 day')->setTime(22, 0)->setTimezone($zone),$date->setTime(7, 0)->setTimezone($zone)];
        }
        if ($since !== null) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $since, new \DateTimeZone('Europe/Amsterdam'));
            if (!$date || $date->format('Y-m-d H:i') !== $since || $date > now()) {
                $this->error('Geef een geldig verstreken tijdstip in Nederlandse tijd op als JJJJ-MM-DD UU:MM.');
                return self::INVALID;
            }
            if (!config('news.use_local_text_ai') || !(config('openai.enabled') ? config('openai.key') : config('news.gemini_key'))) {
                $this->error('Voor een tweede beoordeling moeten Ollama en Gemini voor nieuws zijn ingesteld.');
                return self::FAILURE;
            }
            $since = $date->setTimezone(new \DateTimeZone(config('app.timezone')))->format('Y-m-d H:i:s');
        }

        $lock = new \App\Services\NewsImportLock(900, $category);
        if (!$lock->get()) {
            $this->warn('De nieuwsvoorraad wordt nu voorbereid. Probeer het opnieuw nadat die ronde klaar is.');
            return self::FAILURE;
        }

        try {
            $candidates = $this->candidates()->when($category !== null, fn ($query) => $query->where('category',$category))
                ->when($articleId!==null, fn ($query) => $query->whereKey((int)$articleId));
            if ($this->option('retry-open')) {
                $restored=0;
                (clone $candidates)->where(function ($query) {
                    $query->whereIn('status',['pending','error'])
                        ->orWhere(fn($ready)=>$ready->where('status','news_ready')->where('category','!=','games')->where(fn($country)=>$country->whereNull('story_country')->orWhere('story_country','')))
                        ->orWhere(fn($rejected)=>$rejected->where('status','rejected')->where('reason','like',NewsImporter::FINAL_EDIT_REJECTION_PREFIX.'%'));
                })->select('id')->chunkById(100,function($articles) use (&$restored){
                    $restored+=Article::whereKey($articles->modelKeys())->update(['status'=>'pending','attempts'=>0,'reason'=>null]);
                    foreach($articles as $article) Cache::forget('news-reserve-deferred:'.$article->id);
                });
                $this->info($restored.' openstaande nieuwsartikelen zijn opnieuw aangeboden.');
            }
            if ($this->option('retry-layout')) {
                $restored=(clone $candidates)->where(function ($query) {
                    $query->where(fn ($pending) => $pending->where('status','pending')->where('attempts','>=',3)
                        ->where('reason','like','AI-formaatfout:%must not have more than 3 items.%'))
                        ->orWhere(fn ($rejected) => $rejected->where('status','rejected')
                            ->where('reason','like',NewsImporter::FINAL_EDIT_REJECTION_PREFIX.'%kort, inhoudelijk tussenkopje%'));
                })->update(['status'=>'pending','attempts'=>2,'reason'=>null]);
                $this->info($restored.' artikelen met een opmaakfout zijn opnieuw aangeboden voor beoordeling.');
            }
            if ($this->option('retry-stalled')) {
                $restored = (clone $candidates)->where('status','pending')->where('attempts',3)->update(['attempts'=>2]);
                $this->info($restored.' wachtende artikelen krijgen bij de volgende serverronde nog één poging.');
            }
            if ($since !== null) {
                $restored = $candidates->whereIn('status',['rejected','insufficient'])->where('attempts','>',0)
                    ->where('updated_at','>=',$since)->update(['status'=>'pending','attempts'=>2,'reason'=>null]);
                $this->info($restored.' afgevallen nieuwsartikelen zijn opnieuw aangeboden voor beoordeling.');
            }
            if ($nightWindow !== null) {
                $restored=0;
                (clone $candidates)->where('created_at','>=',$nightWindow[0])->where('created_at','<',$nightWindow[1])
                    ->where(fn($query)=>$query->whereIn('status',['rejected','insufficient','error'])
                        ->orWhere(fn($pending)=>$pending->where('status','pending')->where('attempts','>',0)))
                    ->select('id')->chunkById(100,function($articles) use (&$restored){
                        $restored+=Article::whereKey($articles->modelKeys())
                            ->whereIn('status',['rejected','insufficient','error','pending'])
                            ->update(['status'=>'pending','attempts'=>0,'reason'=>null]);
                        foreach($articles as $article) Cache::forget('news-reserve-deferred:'.$article->id);
                    });
                $this->info($restored.' nieuwsartikelen uit de gekozen nacht zijn opnieuw aangeboden.');
            }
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

    private function stock(ArticlePhotoFinder $photos, Rights $rights, ?string $category=null)
    {
        if(config('news_stock.enabled'))return app(\App\Services\DailyNewsStock::class)->ready()->groupBy('category');
        return $this->candidates()->when($category,fn($query)=>$query->where('category',$category))->where('status','news_ready')
            ->where('photo->style',LichtpuntIllustrationPrompt::PHOTO_STYLE)->get()
            ->filter(fn(Article $article)=>StorySeo::readable($article) && $rights->permitted($article) && $photos->current($article))
            ->groupBy('category');
    }
}
