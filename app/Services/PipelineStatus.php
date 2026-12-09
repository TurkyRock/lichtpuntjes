<?php
namespace App\Services;

use App\Models\{Article,LocalAiJob,LaptopImageJob};
use Illuminate\Support\Facades\{Cache,File};

final class PipelineStatus
{
    private function queue(string $model,bool $text): array
    {
        $query=$model::query();
        if($text)$query->where('expires_at','>',now());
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

    public function snapshot(bool $includeNewsArticles=false): array
    {
        $text=$this->queue(LocalAiJob::class,true);$images=$this->queue(LaptopImageJob::class,false);$alerts=[];
        $last=Cache::get('lichtpunt-pipeline-scheduler-seen');
        $minutes=is_int($last)?max(0,(int)floor((now()->timestamp-$last)/60)):null;
        if($minutes!==null&&$minutes>=5)$alerts[]='ACTIE: minuutplanner is '.$minutes.' minuten niet gezien. Controleer Plesk Geplande taken; schedule:run moet elke minuut draaien.';
        if($minutes===null)$alerts[]='LET OP: minuutplanner nog niet bevestigd. Voer schedule:run uit en controleer de Plesk-planning.';
        foreach(['Tekst'=>$text,'Beeld'=>$images] as $name=>$q){
            if($q['failed'])$alerts[]='ACTIE: '.$name.' heeft '.$q['failed'].' mislukte opdracht(en). '.($name==='Tekst'?'Bekijk local-ai:status; herhaal niet voortdurend mislukte opdrachten.':'Bekijk news:image-status en de laptopmeldingen.');
            if($q['expired_leases'])$alerts[]='LET OP: '.$name.' heeft '.$q['expired_leases'].' verlopen verwerking(en). Controleer of de laptopworker nog verbinding heeft; opdrachten kunnen opnieuw worden opgehaald.';
            $active=$text['processing']+$images['processing']-$text['expired_leases']-$images['expired_leases'];
            if($q['ready']&&$active===0&&$q['oldest_ready_minutes']>=15)$alerts[]='ACTIE: '.$name.' wacht al '.$q['oldest_ready_minutes'].' minuten zonder actieve verwerking. Controleer de laptopworker, verbinding en ComfyUI; verwijder de wachtrij niet.';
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
        return ['opennewswire'=>Cache::get('news-opennewswire:last'),'stock'=>config('news_stock.enabled')?app(DailyNewsStock::class)->snapshot():null,'hourly'=>$this->hourly(),'text'=>$text,'images'=>$images,'scheduler_minutes_ago'=>$minutes,'batch_retry_at'=>$retry,
            'news_import_open'=>\App\Support\NewsImportWindow::isOpen(),'alerts'=>$alerts]
            + ($includeNewsArticles?['news_articles'=>$this->recentNewsArticles()]:[]);
    }

    private function recentNewsArticles(): array
    {
        $articles=Article::where('origin','news')->where('updated_at','>=',now()->subMinutes(30))
            ->whereIn('status',['pending','news_ready','rejected','insufficient','draft','error','published'])
            ->latest('updated_at')->latest('id')->limit(30)
            ->get(['id','status','reason','attempts','hidden_at','updated_at']);
        if ($articles->isEmpty()) return [];

        $images=LaptopImageJob::where('target_type','article')->whereIn('target_id',$articles->modelKeys());
        $latestImages=(clone $images)->selectRaw('MAX(id)')->groupBy('target_id');
        $jobs=$images->whereIn('id',$latestImages)->get(['target_id','status','failure_code','result'])->keyBy('target_id');
        $secondOpinions=Cache::many($articles->map(fn($article)=>'news-pipeline-gemini:'.$article->id)->all());

        return $articles->reverse()->map(function ($article) use ($jobs,$secondOpinions) {
            $job=$jobs->get($article->id);
            $reason=in_array($article->status,['rejected','insufficient','draft','error'],true)
                || ($article->status==='pending' && $article->attempts>=3) ? $article->reason : null;
            $visualReason=$job && in_array($job->status,['rejected','failed'],true)
                ? ($job->result['visual_review']['reason']??$job->failure_code):null;
            $clean=fn($value)=>is_string($value)?\Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish(strip_tags($value)),300):null;
            return [
                'id'=>$article->id,'status'=>$article->hidden_at?'hidden':$article->status,'attempts'=>$article->attempts,
                'reason'=>$clean($reason),'gemini'=>$secondOpinions['news-pipeline-gemini:'.$article->id]??null,
                'image_status'=>$job?->status,'image_reason'=>$clean($visualReason),
            ];
        })->values()->all();
    }
}
