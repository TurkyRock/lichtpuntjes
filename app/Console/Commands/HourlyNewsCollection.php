<?php
namespace App\Console\Commands;

use App\Models\Article;
use App\Services\{ArticlePhotoFinder,GeminiTemporaryException,ImageBudgetException,LichtpuntIllustrationPrompt,NewsCategoryBalance,NewsDuplicates,NewsImporter};
use App\Support\StorySeo;
use App\Services\NewsFeeds\Pool;
use App\Services\NewsDataRateLimitException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Cache,DB,File,Log};
use Illuminate\Support\Sleep;

class HourlyNewsCollection extends Command
{
    protected $signature='news:hourly {--per-category= : Nieuwe artikelen per nieuwscategorie; standaard 1} {--resume : Hervat alleen een bestaande onafgeronde ronde}';
    protected $description='Vul een hervatbare uurronde met gecontroleerde artikelen met beeld per nieuwscategorie';
    private array $state=[];
    private float $deadline;
    private string $path;
    private int $target;

    private function save():void {
        File::ensureDirectoryExists(dirname($this->path));
        $json=json_encode($this->state,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT);
        retry(3,fn()=>File::replace($this->path,$json),40,fn($error)=>$error instanceof \ErrorException);
    }
    private function counts():array {
        $counts=array_fill_keys(NewsCategoryBalance::CATEGORIES,0);
        if(!$this->state['selected'])return $counts;
        $actual=Article::whereIn('id',array_keys($this->state['selected']))->where('origin','news')->whereNull('hidden_at')->where('status','published')
            ->select('category')->selectRaw('count(*) as total')->groupBy('category')->pluck('total','category');
        foreach($counts as $cat=>$_)$counts[$cat]=(int)($actual[$cat]??0);
        return $counts;
    }
    private function report():void {
        foreach($this->counts() as $cat=>$count)$this->line(StorySeo::CATEGORIES[$cat][0].': '.$count.'/'.$this->target.' nieuw.');
    }
    private function paused(string $reason,int $exit=2):int {
        $this->warn($reason);$this->report();
        $this->line('Voortgang bewaard. Hervat met: php -d memory_limit=512M artisan news:hourly --per-category='.$this->target);
        return $exit;
    }
    public function handle(NewsImporter $importer,ArticlePhotoFinder $photos):int {
        if(!\App\Support\NewsImportWindow::isOpen()){$this->info(\App\Support\NewsImportWindow::PAUSED);return self::SUCCESS;}
        if($this->option('resume')){
            $path=(string)config('news_hourly.state_file');
            if(!File::exists($path))return self::SUCCESS;
            $saved=json_decode(File::get($path),true,512,JSON_THROW_ON_ERROR);
            if(is_array($saved)&&($saved['finished']??false))return self::SUCCESS;
            if(is_array($saved)&&is_int($saved['target']??null)&&$saved['target']>=1&&$saved['target']<=20)$this->input->setOption('per-category',$saved['target']);
        }
        if(!app(\App\Services\Maintenance\StorageUsage::class)->importsAllowed()){$this->warn('Nieuwsimport gepauzeerd: opslag bijna vol. Zie /beheer/opslag.');return self::SUCCESS;}

        $raw=(string)($this->option('per-category')??config('news_hourly.per_category',1));
        if(!ctype_digit($raw)||(int)$raw<1||(int)$raw>20){$this->error('--per-category moet tussen 1 en 20 liggen.');return self::INVALID;}
        $this->target=(int)$raw;$this->path=(string)config('news_hourly.state_file');
        $seconds=max(60,(int)config('news_hourly.max_seconds',3300));if(config('news.use_local_text_ai'))$seconds=min($seconds,45);$this->deadline=microtime(true)+$seconds;
        $lock=Cache::lock('lichtpunt-import',$seconds+900);
        if(!$lock->get()){$this->warn('Er loopt al een import. Deze uurronde wordt niet tegelijk gestart.');return self::SUCCESS;}
        try {
            if(File::exists($this->path)){
                $saved=json_decode(File::get($this->path),true,512,JSON_THROW_ON_ERROR);
                if(!is_array($saved)||($saved['version']??null)!==1||!is_array($saved['selected']??null)||!is_int($saved['target']??null)||!is_string($saved['hour']??null))throw new \RuntimeException('Ongeldige voortgang.');
                $this->state=$saved;
            }
            $hour=now('UTC')->format('Y-m-d-H');
            if($this->option('resume')&&(!$this->state||$this->state['hour']!==$hour||($this->state['finished']??false)))return self::SUCCESS;
            if(!empty($this->state['retry_at'])){
                $retryAt=\Carbon\CarbonImmutable::parse($this->state['retry_at']);
                if(!$retryAt->isFuture()){$this->state['retry_at']=null;$this->save();}
            }
            if($this->state&&($this->state['finished']??false)&&$this->state['hour']===$hour){$this->info('Deze uurronde is al afgerond. Er worden geen extra artikelen geplaatst.');return self::SUCCESS;}
            if(!$this->state||$this->state['hour']!==$hour){
                if($this->state){File::ensureDirectoryExists(dirname($this->path).'/completed');File::replace(dirname($this->path).'/completed/'.$this->state['hour'].'.json',json_encode($this->state,JSON_THROW_ON_ERROR));}
                $this->state=['version'=>1,'hour'=>$hour,'started_at'=>now()->toIso8601String(),'target'=>$this->target,'selected'=>[],'cursors'=>[],'exhausted'=>[],'visits'=>[],'retry_at'=>null,'finished'=>false];$this->save();
            }elseif($this->state['target']!==$this->target){$this->error('Er staat nog een ronde open met --per-category='.$this->state['target'].'. Rond die eerst af.');return self::FAILURE;}
            $this->state+=['cursors'=>[],'exhausted'=>[],'visits'=>[],'retry_at'=>null];
            $this->info('Doel: '.$this->target.' nieuwe artikelen met beeld per categorie, '.($this->target*count(NewsCategoryBalance::CATEGORIES)).' in totaal. Bestaande artikelen blijven behouden.');
            $cursors=$this->state['cursors'];$exhausted=$this->state['exhausted'];$visits=$this->state['visits'];$imageFailed=[];$waitingImages=[];$pages=0;$assessed=false;
            while(true){
                if(!\App\Support\NewsImportWindow::isOpen())return $this->paused(\App\Support\NewsImportWindow::PAUSED,self::SUCCESS);
                $counts=$this->counts();$missing=array_keys(array_filter($counts,fn($count)=>$count<$this->target));
                if(!$missing){$this->state['finished']=true;$this->state['finished_at']=now()->toIso8601String();$this->save();$this->report();$this->info('Uurronde compleet: '.($this->target*count(NewsCategoryBalance::CATEGORIES)).' nieuwe artikelen met beeld.');return self::SUCCESS;}
                if(microtime(true)>=$this->deadline)return $this->paused('Uitvoeringstijd bereikt. De volgende uitvoering gaat verder met deze ronde.');
                $waitingByCategory=array_count_values($waitingImages);
                $needsCandidates=array_values(array_filter($missing,fn($cat)=>$counts[$cat]+($waitingByCategory[$cat]??0)<$this->target));
                $readyQuery=Article::where('origin','news')->whereNull('hidden_at')->where('status','news_ready')->whereIn('category',$needsCandidates)->whereNotIn('id',[...$imageFailed,...array_keys($waitingImages)])->latest('published_at')->latest('id');
                $ready=(clone $readyQuery)->where('published_at','>=',now()->subDays(30))
                    ->where('photo->style',LichtpuntIllustrationPrompt::PHOTO_STYLE)->first() ?? $readyQuery->first();
                if($ready){
                    if(!app(\App\Services\NewsFeeds\Rights::class)->permitted($ready)){$ready->update(['status'=>'draft','reason'=>'Bronrechten niet vastgesteld; geen nieuw beeld of publicatie.']);continue;}
                    if(app(NewsDuplicates::class)->hideIfDuplicate($ready)){$ready->save();continue;}
                    try {
                        if(data_get($ready->photo,'style')!==LichtpuntIllustrationPrompt::PHOTO_STYLE||!$photos->current($ready)){
                            $this->line('#'.$ready->id.' passende afbeelding maken/controleren');
                            $ready->update(['photo'=>array_merge($ready->photo??[],['requested_style'=>LichtpuntIllustrationPrompt::PHOTO_STYLE])]);
                            if(!$photos->attach($ready)){$imageFailed[]=$ready->id;continue;}
                        }
                        $ready->refresh();if(!$photos->current($ready)){$imageFailed[]=$ready->id;continue;}
                    }catch(\App\Services\ImagePendingException|\App\Services\LocalAiPending $e){
                        $waitingImages[$ready->id]=$ready->category;
                        $this->line('#'.$ready->id.' wacht op beeld of beeldcontrole. Andere categorieën gaan verder.');
                        continue;
                    }
                    catch(\App\Services\ArticleImageRejected $e){$imageFailed[]=$ready->id;$this->warn('#'.$ready->id.' '.$e->getMessage());continue;}
                    catch(ImageBudgetException $e){return $this->paused($e->getMessage());}
                    catch(\Throwable $e){Log::warning('Hourly news image deferred',['article_id'=>$ready->id,'exception'=>get_class($e)]);$imageFailed[]=$ready->id;$this->warn('#'.$ready->id.' technische beeldfout ('.class_basename($e).'); ander artikel zoeken.');continue;}
                    // Persist the selection BEFORE publishing: a crash between DB update and file save cannot double the quota.
                    $this->state['selected'][(string)$ready->id]=$ready->category;$this->save();
                    DB::transaction(function()use($ready){
                        $a=Article::whereKey($ready->id)->lockForUpdate()->first();
                        if($a&&$a->origin==='news'&&!$a->hidden_at&&$a->status==='news_ready'&&in_array($a->category,NewsCategoryBalance::CATEGORIES,true)&&$this->counts()[$a->category]<$this->target)$a->update(['status'=>'published','published_at'=>$a->published_at??now()]);
                    });
                    $this->line('#'.$ready->id.' '.$ready->fresh()->status);continue;
                }
                $candidate=Article::where('origin','news')->whereNull('hidden_at')->whereIn('status',['pending','error'])->where('attempts','<',3)
                    ->where(fn($q)=>$q->whereIn('category',$needsCandidates)->orWhereNull('category'))->latest('published_at')->latest('id')->first();
                if($candidate){
                    if($assessed&&!config('news.use_local_text_ai'))Sleep::for(max(0,(int)config('news_hourly.assessment_delay',8)))->seconds();$assessed=true;
                    $this->line('#'.$candidate->id.' positief nieuws beoordelen');
                    try{$importer->assess($candidate,true,'news_ready');}
                    catch(\App\Services\LocalAiPending $e){throw $e;}
                    catch(GeminiTemporaryException $e){
                        preg_match('/^Gemini HTTP (408|429|500|502|503|504)\.$/D',$e->getMessage(),$status);
                        $cause=$e instanceof \App\Services\AiWaitException?$e->reason:(isset($status[1])?'HTTP '.$status[1]:'verbindingsfout of time-out');
                        $this->state['finished']=true;
                        $this->state['finished_at']=now()->toIso8601String();
                        $this->state['finish_reason']='gemini_unavailable';
                        $this->save();
                        $this->warn('#'.$candidate->id.' Gemini tijdelijk niet beschikbaar ('.$cause.'). Ronde afgesloten; op het volgende geplande uur proberen we opnieuw.');
                        $this->report();
                        return self::SUCCESS;
                    }
                    catch(\App\Services\NewsServiceException $e){
                        if(!config('news.use_local_text_ai')||!str_starts_with($e->getMessage(),'Lokale AI-opdracht mislukt')&&!str_starts_with($e->getMessage(),'Lokaal antwoord heeft een ongeldig formaat'))throw $e;
                        $candidate->update(['status'=>'error','attempts'=>3,'reason'=>'Lokale AI leverde na de beschikbare pogingen geen geldig antwoord. Technisch overgeslagen, niet inhoudelijk afgekeurd.']);
                        $this->warn('#'.$candidate->id.' technisch overgeslagen; een andere kandidaat wordt gezocht.');continue;
                    }
                    $this->line('#'.$candidate->id.' '.$candidate->fresh()->status);continue;
                }
                if (!$needsCandidates) return $this->paused('De resterende artikelen wachten op beeld of beeldcontrole.',self::SUCCESS);
                if (config('news-feeds.enabled')) {
                    foreach ($needsCandidates as $category) {
                        if ($article=app(Pool::class)->select(null,$category)) {
                            $this->line(StorySeo::CATEGORIES[$category][0].': kandidaat uit gecontroleerde uitgeversaanvoer #'.$article->id.'.');
                            continue 2;
                        }
                    }
                }
                if(!empty($this->state['retry_at'])){
                    return $this->paused('NewsData heeft tijdelijk een aanvraaglimiet bereikt. Nieuwe aanvragen vanaf '.\Carbon\CarbonImmutable::parse($this->state['retry_at'])->timezone('Europe/Amsterdam')->format('d-m H:i').'.',self::SUCCESS);
                }
                $sources=array_values(array_diff($needsCandidates,$exhausted));
                if(!$sources){
                    if ($waitingImages) return $this->paused('De resterende beeldopdrachten staan open.',self::SUCCESS);
                    if(config('news-feeds.strict_publisher_rights',true)){
                        $this->state['finished']=true;$this->state['limited_supply']=true;$this->state['finished_at']=now()->toIso8601String();$this->save();$this->report();
                        $this->info('Uurronde afgesloten met beschikbaar toegelaten aanbod; de volgende uurronde probeert opnieuw.');return self::SUCCESS;
                    }
                    return $this->paused('De beschikbare bronpaginas bevatten nu onvoldoende geschikte artikelen voor alle categorieen.');
                }
                if((int)config('news_hourly.max_pages',0)>0&&$pages>=(int)config('news_hourly.max_pages'))return $this->paused('Bronpaginalimiet voor deze uitvoering bereikt. De ronde is nog niet compleet.');
                usort($sources,fn($a,$b)=>(($visits[$a]??0)<=>($visits[$b]??0))?:($counts[$a]<=>$counts[$b]));$cat=$sources[0];
                try {
                    $page=$importer->fetchPage($cursors[$cat]??null,$cat);
                } catch (NewsDataRateLimitException $e) {
                    $this->state['retry_at']=$e->retryAt->toIso8601String();
                    $this->save();
                    $this->warn('NewsData heeft de aanvraag tijdelijk begrensd (HTTP 429). Uitgeversaanvoer blijft beschikbaar.');
                    continue;
                }
                $pages++;$visits[$cat]=($visits[$cat]??0)+1;
                if(empty($page['next'])||($page['next']===($cursors[$cat]??null)&&!NewsImporter::advancedPublisherCursor($page,$cat)))$exhausted[]=$cat;
                $cursors[$cat]=$page['next']??null;$this->state['cursors']=$cursors;$this->state['exhausted']=array_values(array_unique($exhausted));$this->state['visits']=$visits;$this->save();
                $this->line(StorySeo::CATEGORIES[$cat][0].': '.count($page['created']).' nieuwe kandidaten opgehaald.');
            }
        }catch(\App\Services\LocalAiPending $e){
            return $this->paused('Lokale AI-opdracht staat klaar. Wachten is normaal; de minuutplanning hervat de ronde automatisch.',self::SUCCESS);
        }catch(\Throwable $e){
            Log::warning('Hourly news paused',['exception'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine()]);
            $message=preg_match('/^(Gemini HTTP \d{3}\.|NewsData HTTP \d{3}\.)$/',$e->getMessage())?$e->getMessage():'Controleer nieuws-/AI-verbinding, configuratie en het Laravel-logboek.';
            if($this->state)return $this->paused('Uurronde onderbroken. '.$message,self::FAILURE);
            $this->error('Voortgang kon niet veilig worden gelezen. Geen artikelen gepubliceerd. '.$message);return self::FAILURE;
        }finally{$lock->release();}
    }
}
