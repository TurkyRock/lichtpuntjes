<?php
namespace App\Services;

use App\Models\{Article,LocalAiJob,LaptopImageJob};
use Illuminate\Support\Facades\{Cache,DB,File};

final class PipelineStatus
{
    private function queue(string $model,bool $text): array
    {
        $query=$model::query();
        if($text)$query->shadow(false)->where('expires_at','>',now());
        $counts=(clone $query)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total','status');
        $ready=(clone $query)->where('status','queued')->where(fn($q)=>$q->whereNull('available_at')->orWhere('available_at','<=',now()));
        $oldest=(clone $ready)->min('available_at')??(clone $ready)->min('created_at');
        $generated=(clone $query)->where('status','generated')->min('updated_at');
        return ['queued'=>(int)($counts['queued']??0),'ready'=>(clone $ready)->count(),
            'processing'=>(int)($counts['processing']??0),'generated'=>(int)($counts['generated']??0),
            'completed'=>(int)($counts['completed']??0)+(int)($counts['applied']??0),
            'failed'=>(int)($counts['failed']??0),
            'expired_leases'=>(clone $query)->where('status','processing')->where('lease_until','<=',now())->count(),
            'oldest_ready_minutes'=>$oldest?max(0,(int)\Carbon\CarbonImmutable::parse($oldest)->diffInMinutes(now(),false)):0,
            'oldest_generated_minutes'=>$generated?max(0,(int)\Carbon\CarbonImmutable::parse($generated)->diffInMinutes(now(),false)):0];
    }

    public function hourly(): array
    {
        if (config('news_stock.enabled')) {
            $at=now(config('news_stock.timezone'));
            $open=in_array($at->hour,config('news_stock.publication_hours'),true);
            $slots=DB::table('news_publication_slots')->where('publication_date',$at->toDateString())
                ->where('publication_hour',$at->hour)->get(['category','article_id','created_at']);
            $visible=$slots->isEmpty()?collect():Article::visible()->whereIn('id',$slots->pluck('article_id'))->pluck('id')->flip();
            $result=[];
            foreach (NewsCategoryBalance::CATEGORIES as $category) {
                $rows=$slots->where('category',$category);
                $published=$rows->pluck('article_id')->unique()->filter(fn($id)=>$visible->has($id))->count();
                $result[$category]=[
                    'hour'=>$at->format('Y-m-d-H'),'published'=>$published,'target'=>1,
                    'status'=>$published?'complete':($rows->isNotEmpty()?'occupied':($open?'waiting':'not_started')),
                    'updated_at'=>$rows->max('created_at'),
                    'waiting_reason'=>match(true) {
                        $published>0=>null,
                        $rows->isNotEmpty()=>'Uurvak bezet, artikel niet meer zichtbaar',
                        !$open=>'Buiten de publicatieuren',
                        default=>null,
                    },
                ];
            }
            return $result;
        }
        $hour=now('UTC')->format('Y-m-d-H');
        $base=(string)config('news_hourly.state_file');
        $result=[];
        foreach(NewsCategoryBalance::CATEGORIES as $category){
            $path=dirname($base).'/categories/'.$category.'/state.json';
            if(!File::exists($path))$path=$base;
            $state=[];$error=false;
            if(File::exists($path)){
                try{$state=json_decode(File::get($path),true,512,JSON_THROW_ON_ERROR);if(!is_array($state))throw new \RuntimeException();}
                catch(\Throwable){$state=[];$error=true;}
            }
            $current=($state['hour']??null)===$hour;
            $ids=array_keys(array_filter($state['selected']??[],fn($selected)=>$selected===$category));
            $count=$current && $ids ? Article::whereIn('id',$ids)->where('origin','news')->where('category',$category)->where('status','published')->whereNull('hidden_at')->count() : 0;
            $target=$current ? (int)($state['target']??config('news_hourly.per_category',1)) : (int)config('news_hourly.per_category',1);
            $result[$category]=['hour'=>$hour,'published'=>$count,'target'=>$target,
                'status'=>$error?'state_error':(!$current?'not_started':($count>=$target?'complete':'waiting')),
                'updated_at'=>$state['updated_at']??$state['started_at']??null,
                'waiting_reason'=>$current?($state['waiting_reason']??null):null];
        }
        return $result;
    }

    public function snapshot(bool $includeNewsArticles=false, ?int $articleId=null): array
    {
        $text=$this->queue(LocalAiJob::class,true);$images=$this->queue(LaptopImageJob::class,false);$alerts=[];
        $last=Cache::get('lichtpunt-pipeline-scheduler-seen');
        $minutes=is_int($last)?max(0,(int)floor((now()->timestamp-$last)/60)):null;
        if ($includeNewsArticles && !\Illuminate\Support\Facades\Schema::hasColumn('articles','news_text_checkpoint')) {
            $alerts[]='ACTIE: opslag van tussenteksten ontbreekt. Draai php artisan migrate --force. Tijdelijk wordt de versleutelde cache gebruikt.';
        }
        if($minutes!==null&&$minutes>=5)$alerts[]='ACTIE: minuutplanner is '.$minutes.' minuten niet gezien. Controleer Plesk Geplande taken; schedule:run moet elke minuut draaien.';
        if($minutes===null)$alerts[]='LET OP: minuutplanner nog niet bevestigd. Voer schedule:run uit en controleer de Plesk-planning.';
        foreach(['Tekst'=>$text,'Beeld'=>$images] as $name=>$q){
            if($q['failed'])$alerts[]='ACTIE: '.$name.' heeft '.$q['failed'].' mislukte opdracht(en). '.($name==='Tekst'?'Bekijk local-ai:status; herhaal niet voortdurend mislukte opdrachten.':'Bekijk news:image-status en de laptopmeldingen.');
            if($q['expired_leases'])$alerts[]='LET OP: '.$name.' heeft '.$q['expired_leases'].' verlopen verwerking(en). Controleer of de laptopworker nog verbinding heeft; opdrachten kunnen opnieuw worden opgehaald.';
            $active=$text['processing']+$images['processing']-$text['expired_leases']-$images['expired_leases'];
            if($q['ready']&&$active===0&&$q['oldest_ready_minutes']>=15){
                // The worker polls between jobs. Queue age alone is not downtime.
                $recentWork=LocalAiJob::shadow(false)->where('status','completed')->where('updated_at','>=',now()->subMinutes(5))->exists()
                    || LaptopImageJob::whereIn('status',['generated','completed','applied'])->where('updated_at','>=',now()->subMinutes(5))->exists();
                $alerts[]=$recentWork
                    ? 'LET OP: '.$name.' heeft een achterstand. Oudste opdracht wacht '.$q['oldest_ready_minutes'].' minuten. De worker heeft onlangs werk afgerond.'
                    : 'ACTIE: '.$name.' wacht al '.$q['oldest_ready_minutes'].' minuten. Geen recente voortgang gezien. Controleer de laptopworker, verbinding en ComfyUI; verwijder de wachtrij niet.';
            }
        }
        if($images['generated']&&$images['oldest_generated_minutes']>=10)$alerts[]='LET OP: '.$images['generated'].' beeld(en) wachten op controle; oudste '.$images['oldest_generated_minutes'].' minuten. Controleer minuutplanner en lokale tekst-/beeldcontrole.';
        if (config('local-ai.enabled')) {
            $recent=Article::query()->where('origin','news')->where('updated_at','>=',now()->subDay());
            $rejected=(clone $recent)->where('status','rejected')->where('reason','like',NewsImporter::FINAL_EDIT_REJECTION_PREFIX.'%');
            $rejectedCount=$rejected->count();
            if ($rejectedCount) {
                $latest=$rejected->latest('updated_at')->latest('id')->limit(5)->get(['id','reason']);
                $ids=$latest->map(fn($article)=>'#'.$article->id)->implode(', ');
                $alerts[]='LET OP: tweede taalcontrole: '.$rejectedCount.' artikel(en) afgekeurd in de afgelopen 24 uur. Laatste: '.$ids.'.';
                if ($article=$latest->first()) {
                    $reason=\Illuminate\Support\Str::squish(substr($article->reason,strlen(NewsImporter::FINAL_EDIT_REJECTION_PREFIX)));
                    $alerts[]='Afkeurreden #'.$article->id.' — '.\Illuminate\Support\Str::limit($reason,240);
                }
            }
            $failed=$recent->where('status','error')->where('reason',NewsImporter::FINAL_EDIT_ERROR)->count();
            if ($failed) {
                $alerts[]='ACTIE: tweede taalcontrole: '.$failed.' technische mislukking(en) in de afgelopen 24 uur.';
            }
        }
        $retry=null;$path=(string)config('laptop-images.news_batch_file',storage_path('app/laptop-news-batch.json'));
        if(File::exists($path)){
            try{$batch=json_decode(File::get($path),true,512,JSON_THROW_ON_ERROR);if(!($batch['finished']??false)&&!empty($batch['retry_at']))$retry=\Carbon\CarbonImmutable::parse($batch['retry_at'])->timezone('Europe/Amsterdam')->format('d-m H:i:s');}
            catch(\Throwable $e){$alerts[]='ACTIE: batchvoortgang kon niet worden gelezen. Bewaar het bestand en controleer het serverlogboek.';}
        }
        $hourly=$this->hourly();
        $stock=config('news_stock.enabled')?app(DailyNewsStock::class)->snapshot():null;
        if ($stock && ($minutes??5)<5) {
            $missing=$empty=[];
            $storagePaused=Cache::get('site-storage-report')['paused']??false;
            foreach ($stock['categories'] as $category=>$row) {
                if (!$row['needed']) continue;
                $seen=Cache::get('news-reserve-seen:'.$category);
                $since=Cache::get('news-reserve-empty:'.$category);
                if (is_int($seen) && $seen<=now()->subMinutes(5)->timestamp) $missing[]=$row['label'];
                if (is_int($since) && $since<=now()->subMinutes(10)->timestamp) $empty[]=$row['label'];
            }
            if ($storagePaused) $alerts[]='ACTIE: nieuwsimport gepauzeerd wegens opslagruimte. Controleer /beheer/opslag.';
            if ($missing) $alerts[]='ACTIE: minuutplanner actief, maar voorraadtaak minstens vijf minuten niet gezien voor '.implode(', ',$missing).'.';
            if ($empty && !$storagePaused) $alerts[]='LET OP: voorraadtaak vindt minstens tien minuten geen beschikbare kandidaat voor '.implode(', ',$empty).'. Controleer bronaanbod en uitgestelde artikelen.';
        }
        return ['opennewswire'=>Cache::get('news-opennewswire:last'),'stock'=>$stock,'hourly'=>$hourly,'text'=>$text,'images'=>$images,'scheduler_minutes_ago'=>$minutes,'batch_retry_at'=>$retry,
            'news_import_open'=>\App\Support\NewsImportWindow::isOpen(),'alerts'=>$alerts]
            + ($includeNewsArticles?['news_articles'=>$this->recentNewsArticles($hourly,$articleId),
                'failed_text_jobs'=>LocalAiJob::failureDetails(),
                'rejected_news_24h'=>Article::where('origin','news')->whereIn('status',['rejected','insufficient'])->where('updated_at','>=',now()->subDay())->count(),
            ]:[]);
    }

    public function imageWorkerProgress(): array
    {
        $stock=app(DailyNewsStock::class);
        $target=(int)config('news_stock.per_category',10);
        $at=now(config('news_stock.timezone'));
        $categories=[];
        foreach (NewsCategoryBalance::CATEGORIES as $category) {
            $categories[]=['label'=>\App\Support\StorySeo::CATEGORIES[$category][0],
                'published'=>$stock->published($category),'target'=>$target,
                'remaining'=>$stock->remainingByGeography($category)+['national'=>0,'international'=>0]];
        }
        $provider=config('openai.enabled')?'OpenAI':(config('news.gemini_enabled')||!config('news.use_local_text_ai')?'Gemini':'Ollama');
        $pause=$provider==='Gemini'?app(AiAvailability::class)->activePause():null;
        return ['provider'=>$provider,
            'gemini_pause'=>$pause?['reason'=>$pause->reason,'retry_at'=>$pause->retryAt->timezone(config('news_stock.timezone'))->format('d-m H:i'),
                'fallback'=>app(AiAvailability::class)->usingGeminiFallback()?'Ollama':null]:null,
            'hour'=>$at->format('Y-m-d H:00 P'),'stock_enabled'=>(bool)config('news_stock.enabled'),
            'categories'=>$categories,'articles'=>$this->recentNewsArticles($this->hourly())];
    }

    public function sourceProgress(): array
    {
        $timezone=config('news_stock.timezone');
        $today=now($timezone);
        $sources=config('news-feeds.sources',[]);
        $checks=DB::table('news_feed_checks')->where('checked_at','>=',$today->copy()->startOfDay()->timezone(config('app.timezone')))
            ->orderBy('checked_at')->get(['source_key','checked_at','message'])->map(fn($row)=>[
                'source'=>$sources[$row->source_key]['name']??$row->source_key,
                'time'=>\Carbon\CarbonImmutable::parse($row->checked_at)->timezone($timezone)->format('H:i:s'),
                'message'=>$row->message,
            ])->all();
        $checks=array_merge($checks,Cache::get('news-local-checks',[]));
        $active=Cache::get('news-source-active');
        if ($active) $checks[]=['source'=>$sources[$active['key']]['name']??$active['key'],
            'time'=>\Carbon\CarbonImmutable::parse($active['started_at'])->timezone($timezone)->format('H:i:s'),'message'=>'Wordt nu gecontroleerd'];
        foreach([...NewsCategoryBalance::CATEGORIES,'all'] as $category) foreach(['national','world'] as $scope) {
            $check=Cache::get('news-source-newsdata:'.$category.':'.$scope);
            if (!$check) continue;
            $at=\Carbon\CarbonImmutable::parse($check['at'])->timezone($timezone);
            if (!$at->isSameDay($today)) continue;
            $checks[]=['source'=>'NewsData · '.($category==='all'?'Alle categorieën':\App\Support\StorySeo::CATEGORIES[$category][0]).' · '.$check['scope'],
                'time'=>$at->format('H:i:s'),'message'=>$check['message']];
        }
        foreach(NewsCategoryBalance::CATEGORIES as $category) {
            $search=Cache::get('news-source-wire:'.$category);
            if (!$search) continue;
            $at=\Carbon\CarbonImmutable::parse($search['at'])->timezone($timezone);
            if ($at->isSameDay($today)) $checks[]=['source'=>'Open Newswire · '.\App\Support\StorySeo::CATEGORIES[$category][0],
                'time'=>$at->format('H:i:s'),'message'=>'Zoekterm: '.$search['term']];
        }
        $wire=Cache::get('news-opennewswire:last');
        if (isset($wire['checked_at'])) {
            $at=\Carbon\CarbonImmutable::parse($wire['checked_at'])->timezone($timezone);
            if ($at->isSameDay($today)) {
                $message = match ((int) ($wire['last_http_error'] ?? 0)) {
                    403 => 'Toegang geweigerd door Open Newswire (HTTP 403).',
                    429 => 'Open Newswire heeft tijdelijk een verzoeklimiet bereikt (HTTP 429).',
                    default => sprintf('%d gevonden, %d toegevoegd, %d zoekfouten.', $wire['found'], $wire['queued'], $wire['errors']),
                };
                $checks[] = ['source'=>'Open Newswire', 'time'=>$at->format('H:i:s'), 'message'=>$message];
            }
        }
        usort($checks,fn($a,$b)=>strcmp($a['time'],$b['time']));
        return ['date'=>$today->toDateString(),'checks'=>$checks];
    }

    private function recentNewsArticles(array $hourly, ?int $articleId=null): array
    {
        $articles=Article::where('origin','news')
            ->when($articleId!==null,fn($query)=>$query->whereKey($articleId),
                fn($query)=>$query->where(fn($recent)=>$recent->where('updated_at','>=',now()->subMinutes(30))
                    ->orWhere(fn($open)=>$open->whereNull('hidden_at')->whereIn('status',['pending','news_ready']))))
            ->whereIn('status',['pending','news_ready','rejected','insufficient','draft','error','published'])
            ->latest('updated_at')->latest('id')->limit(30)
            ->get();
        if ($articleId===null) {
            // Keep the normal recent feed, including publications, and add older unresolved approvals.
            $backlog=Article::where('origin','news')->whereNull('hidden_at')
                ->where(fn($q)=>$q->whereNotNull('news_first_approved_at')->orWhereNotNull('news_preparation_slot'))
                ->whereIn('status',['pending','error','news_ready'])->whereNotIn('id',$articles->modelKeys())
                ->latest('updated_at')->latest('id')->get();
            $articles=$articles->merge($backlog);
        }
        if ($articles->isEmpty()) return [];

        $images=LaptopImageJob::where('target_type','article')->whereIn('target_id',$articles->modelKeys());
        $latestImages=(clone $images)->selectRaw('MAX(id)')->groupBy('target_id');
        $jobs=$images->whereIn('id',$latestImages)->get(['target_id','status','failure_code','result'])->keyBy('target_id');
        $secondOpinions=config('news.gemini_enabled')
            ? Cache::many($articles->map(fn($article)=>'news-pipeline-gemini:'.$article->id)->all())
            : [];
        $stages=Cache::many($articles->map(fn($article)=>'news-pipeline-stage:'.$article->id)->all());
        $stock=app(DailyNewsStock::class);
        $inStockWindow=$stock->candidates()->whereIn('id',$articles->modelKeys())->pluck('id')->flip();

        return $articles->reverse()->map(function ($article) use ($jobs,$secondOpinions,$stages,$stock,$inStockWindow,$hourly) {
            $job=$jobs->get($article->id);
            $reason=in_array($article->status,['rejected','insufficient','draft','error'],true)
                || ($article->status==='pending' && $article->attempts>=3) ? $article->reason : null;
            $visualReason=$job && in_array($job->status,['rejected','failed'],true)
                ? ($job->result['visual_review']['reason']??$job->failure_code):null;
            $clean=fn($value)=>is_string($value)?\Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish(strip_tags($value)),300):null;
            $blocker=null;
            if ($article->status==='news_ready' && !$article->hidden_at) {
                $blocker=$inStockWindow->has($article->id)?$stock->readinessBlocker($article):'Buiten het publicatievenster van de nieuwsvoorraad';
                if (!$job || $job->status==='applied') $reason=$blocker;
            }
            [$step,$label]=match (true) {
                (bool)$article->hidden_at => [0,'Verborgen'],
                $article->status==='published' => [6,'Gepubliceerd'],
                $article->status==='news_ready' && (!$job || $job->status==='applied') && $inStockWindow->has($article->id)
                    && (!\App\Support\StorySeo::readable($article) || !app(NewsTextAudit::class)->current($article)) => [3,'Wacht op eindcontrole van de tekst'],
                $article->status==='news_ready' && !$job && !$inStockWindow->has($article->id) => [4,'Buiten het publicatievenster'],
                $article->status==='news_ready' && ($blocker===null || $job?->status==='applied') => $blocker===null?[5,'Klaar voor publicatie']:[4,'Wacht op publicatiecontrole'],
                $article->status==='news_ready' => [4,match($job?->status){
                    'queued'=>'Beeld wacht op ComfyUI', 'processing'=>'ComfyUI maakt het beeld',
                    'generated','completed'=>'Beeld wordt gecontroleerd of gekoppeld',
                    'rejected'=>'Beeld afgekeurd, wacht op herkansing', 'failed'=>'Beeldopdracht mislukt',
                    default=>'Tekst goedgekeurd, beeld wordt voorbereid',
                }],
                $article->status==='error' && str_starts_with((string)$reason,NewsImporter::TEXT_REPAIR_PREFIX) => [2,'Automatisch tekstherstel gepland'],
                $article->status==='rejected' || $article->status==='insufficient' => [0,'Afgekeurd'],
                in_array($article->status,['pending','error'],true) && $article->news_first_approved_at
                    => $stages['news-pipeline-stage:'.$article->id]??[2,'Inhoudelijk goedgekeurd, wacht op tekstherstel'],
                $article->status==='draft' || $article->status==='error' => [0,'Verwerking onderbroken'],
                $article->attempts>=3 => [0,'Poginglimiet bereikt'],
                config('news_stock.enabled') && !$article->news_preparation_slot && !isset($stages['news-pipeline-stage:'.$article->id])
                    => [1,'In de wachtrij voor een vrije werkplek'],
                default => $stages['news-pipeline-stage:'.$article->id]??[1,'Wacht op bron- en nieuwsbeoordeling'],
            };
            if ($step===2 && $label==='Automatisch tekstherstel gepland') {
                $retryAt = Cache::get('news-reserve-deferred:'.$article->id);
                if (is_int($retryAt) && $retryAt > now()->timestamp) {
                    $label .= ' vanaf '.\Carbon\CarbonImmutable::createFromTimestamp($retryAt, config('news_stock.timezone'))->format('d-m H:i');
                }
            }
            if ($step===5 && config('news_stock.enabled')) {
                $reason=match ($hourly[$article->category]['status']??null) {
                    'complete','occupied'=>'Dit uur is al gebruikt voor deze categorie',
                    'not_started'=>sprintf('Nachtvoorraad, publicatierondes vanaf %02d:00 (Nederlandse tijd)',min(config('news_stock.publication_hours'))),
                    default=>null,
                };
            }
            return [
                'id'=>$article->id,'status'=>$article->hidden_at?'hidden':$article->status,'attempts'=>$article->attempts,
                'title'=>$clean($article->nl['title']??$article->source_title),
                'category'=>\App\Support\StorySeo::CATEGORIES[$article->category][0]??null,
                'first_approved'=>(bool)$article->news_first_approved_at,
                'reason'=>$clean($reason),'gemini'=>$secondOpinions['news-pipeline-gemini:'.$article->id]??null,
                'image_status'=>$job?->status,'image_reason'=>$clean($visualReason),
                'step'=>$step,'step_label'=>$label,
            ];
        })->values()->all();
    }
}
