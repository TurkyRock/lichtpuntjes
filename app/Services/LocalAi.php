<?php
namespace App\Services;
use App\Models\LocalAiJob;
use Illuminate\Support\Facades\{Cache,DB};
class LocalAi {
 public const NEWS_MODEL = 'qwen3.5:9b';
 public static function modernNews(?int $id): bool {
  // A pre-upgrade config cache lacks this key. An explicitly empty value still disables routing.
  $from=config('local-ai.news_from','2026-12-31 13:40:00');
  if (!$id || !$from) return false;
  return \App\Models\Article::whereKey($id)->where('origin','news')
   ->where('created_at','>=',$from)->exists();
 }
 public function ask(string $system,array $data,array $schema,?array $image=null,?string $kind=null,?int $articleId=null):array {
  if(config('openai.enabled'))return app(OpenAiJson::class)->ask($system,$data,$schema,$image);
  if(config('news.gemini_enabled'))return app(GeminiJson::class)->ask($system,$data,$schema,$image,['kind'=>$kind,'article_id'=>$articleId]);
  return $this->askOnLaptop($system,$data,$schema,$image,$kind,$articleId);
 }
 public function askOnLaptop(string $system,array $data,array $schema,?array $image=null,?string $kind=null,?int $articleId=null):array {
  if(isset($data['__privacy_owner_id'])){
   $owners=array_unique(array_merge([(int)$data['__privacy_owner_id']],$data['__privacy_related_user_ids']??[]));sort($owners);
   $subjects=$data['__privacy_subjects']??[];
   $kind=$subjects[0]['kind']??$kind;
   unset($data['__privacy_owner_id'],$data['__privacy_related_user_ids'],$data['__privacy_subjects']);
   $answer=DB::transaction(function()use($owners,$subjects,$system,$data,$schema,$image,$kind,$articleId){
    foreach($owners as $owner)if(!\App\Models\User::whereKey($owner)->lockForUpdate()->first(['id']))throw new NewsServiceException('Account bestaat niet meer; geen AI-opdracht opgeslagen.');
    foreach($subjects as $subject){$class=match($subject['kind']){'comment'=>\App\Models\Comment::class,'moment'=>\App\Models\PositiveMoment::class,'story'=>\App\Models\LightspotSubmission::class,default=>throw new NewsServiceException('Onbekende bijdrage.')};if(!$class::whereKey($subject['id'])->lockForUpdate()->first(['id']))throw new NewsServiceException('Bijdrage is verwijderd; geen AI-opdracht opgeslagen.');}
    try{return $this->askOnLaptop($system,$data,$schema,$image,$kind,$articleId);}catch(LocalAiPending $pending){return $pending;}
   });
   if($answer instanceof LocalAiPending)throw $answer;
   return $answer;
  }

  if($image!==null && (!isset($data['article'],$data['brief'])))throw new NewsServiceException('Profielfoto’s gaan in lokale modus naar handmatige controle.');
  $model=$kind==='news_repair'?NewsShadowReview::MODEL:(string)config($image!==null?'local-ai.vision_model':'local-ai.model');
  if ($image===null && in_array($kind,['news','news_repair'],true) && self::modernNews($articleId)) {
   $model=self::NEWS_MODEL;
  }
  if(!preg_match('/^[a-zA-Z0-9_.:-]{1,80}$/D',$model)||str_contains(strtolower($model),'cloud'))throw new NewsServiceException('Stel een lokaal model in, bijvoorbeeld qwen3:8b.');
  $payload=['system'=>$system,'data'=>$data,'schema'=>$schema];
  if($image!==null){if(!in_array($image['mime']??'', ['image/jpeg','image/png'],true)||!is_string($image['bytes']??null)||strlen($image['bytes'])>2000000)throw new NewsServiceException('Lokale beeldcontrole: afbeelding te groot of ongeldig.');$payload['image']=['mime'=>$image['mime'],'base64'=>base64_encode($image['bytes'])];}$json=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  if(strlen($json)>3000000)throw new NewsServiceException('Lokale AI-opdracht te groot; handmatige controle nodig.');
  $key=hash_hmac('sha256',$model."\n".$json,(string)config('app.key'));
  // Metadata is encrypted with the payload, excluded from the request key and model input.
  $payload['job_kind']=$kind;
  $payload['article_id']=$articleId;
  LocalAiJob::where('request_key',$key)->where('expires_at','<=',now())->delete();
  $job=LocalAiJob::firstOrCreate(['request_key'=>$key],['model'=>$model,'payload'=>$payload,'available_at'=>now(),'expires_at'=>now()->addHours((int)config('local-ai.retention_hours',24))]);
  if (($job->wasRecentlyCreated || $job->status==='queued') && $kind==='news' && !$image && isset($schema['properties']['scene'],$schema['properties']['must_show'])) {
   Cache::put('local-ai-brief:'.$job->id,true,now()->addMinutes(10));
  }
  if (($job->wasRecentlyCreated || $job->status==='queued') && !$image && $articleId
      && in_array($kind,['news','news_repair'],true)
      && \App\Models\Article::whereKey($articleId)->whereNotNull('news_first_approved_at')->exists()) {
   Cache::put('local-ai-finish:'.$job->id,true,$job->expires_at);
  }
  if($articleId&&!($job->payload['article_id']??null))$job->update(['payload'=>array_merge($job->payload,['job_kind'=>$kind,'article_id'=>$articleId])]);
  if($job->status==='completed'){
   $result=$job->result;
   if(!is_array($result)||!LocalAiSchema::valid($result,$schema))throw new NewsServiceException('Lokaal antwoord heeft een ongeldig formaat.');
   // Model confidence is not calibrated evidence. Test mode requires a human for user moderation.
   if(config('local-ai.human_review')&&$kind!=='moment'&&isset($result['confidence'])&&in_array('doubt',$schema['properties']['decision']['enum']??[],true)&&!str_contains($system,'HUMAN-approved')){
    $result['confidence']=0;
    if(isset($result['reason']))$result['reason']='Lokale AI-proefstand: een beheerder beoordeelt deze bijdrage.';
    if(isset($result['reason_nl']))$result['reason_nl']='Lokale AI-proefstand: een beheerder beoordeelt deze bijdrage.';
    if(isset($result['reason_en']))$result['reason_en']='Local AI trial mode: an administrator reviews this contribution.';
   }
   return $result;
  }
  if($job->status==='failed'){
   if(($job->payload['failure_code']??null)==='context_limit')throw new NewsServiceException(self::CONTEXT_LIMIT);
   throw new NewsServiceException('Lokale AI-opdracht mislukt. Controleer de laptop of laat handmatig beoordelen.');
  }
  throw new LocalAiPending($job->id);
 }
 public function claim(bool $shadow=false,bool $newsRepair=false,bool $modern=false):?array {
  if(config('openai.enabled') || (config('news.gemini_enabled') && !app(AiAvailability::class)->usingGeminiFallback()))return null;
  if($shadow && (!config('local-ai.news_shadow') || config('local-ai.model')!=='qwen3:8b'))return null;
  if(!$shadow && $newsRepair)Cache::put('local-ai-news-repair-worker',true,now()->addMinutes(15));
  return DB::transaction(function()use($shadow,$newsRepair,$modern){
   $available=LocalAiJob::where('expires_at','>',now())->where('available_at','<=',now())->where(fn($q)=>$q->where('status','queued')->orWhere(fn($q)=>$q->where('status','processing')->where('lease_until','<=',now())));
   if (!$modern) $available->where('model','!=',self::NEWS_MODEL);
   if($shadow && (clone $available)->shadow(false)->exists())return null;
   $jobs=$available->shadow($shadow);
   if(!$shadow){
    if(!$newsRepair && config('local-ai.model')!==NewsShadowReview::MODEL)$jobs->where('model','!=',NewsShadowReview::MODEL);
    $visionModel=config('local-ai.vision_model');
    if ($visionModel!==config('local-ai.model')) {
     // Finish images already generated before opening more text reviews.
     $jobs->orderByRaw('CASE WHEN model = ? THEN 0 ELSE 1 END',[$visionModel]);
    }
    // Keep the encrypted payload out of the scheduling query. A missing hint falls back to FIFO.
    $ids=(clone $jobs)->orderBy('id')->limit(24)->pluck('id')->all();
    if (count($ids)>1) {
     $priority=[];
     foreach (['local-ai-brief:', 'local-ai-finish:'] as $prefix) {
      $hints=Cache::many(array_map(fn($id)=>$prefix.$id,$ids));
      $priority[]=array_values(array_filter($ids,fn($id)=>!empty($hints[$prefix.$id])));
     }
     if (array_filter($priority)) {
      $sql='CASE WHEN available_at <= ? THEN 0';
      $bindings=[now()->subMinutes(5)];
      foreach ($priority as $rank=>$group) {
       if (!$group) continue;
       $sql.=' WHEN id IN ('.implode(',',array_fill(0,count($group),'?')).') THEN '.($rank+1);
       array_push($bindings,...$group);
      }
      $jobs->orderByRaw($sql.' ELSE 3 END',$bindings);
     }
    }
   }
   $job=$jobs->orderBy('id')->lockForUpdate()->first();
   if(!$job)return null;
   if($job->claims>=(int)config('local-ai.max_claims',3)){$job->update(['status'=>'failed','lease_hash'=>null,'lease_until'=>null,'payload'=>array_merge($job->payload,['failure_code'=>'lease_expired'])]);return null;}
   $lease=bin2hex(random_bytes(32));$job->update(['status'=>'processing','claims'=>$job->claims+1,'lease_hash'=>hash('sha256',$lease),'lease_until'=>now()->addSeconds((int)config('local-ai.lease_seconds',180))]);
   $payload=$job->payload;
   return ['id'=>$job->id,'lease'=>$lease,'model'=>$job->model,'system'=>$payload['system'],'data'=>$payload['data'],'schema'=>LocalAiSchema::forWorker($payload),'image'=>$payload['image']??null,'shadow'=>$shadow,'news_repair'=>($payload['job_kind']??null)==='news_repair']+\App\Support\LocalAiJobLabel::metadata($payload);
  });
 }
 private function locked(int $id,string $lease,bool $completed=false):LocalAiJob {
  $j=LocalAiJob::whereKey($id)->lockForUpdate()->first();
  abort_unless($j&&$j->expires_at->isFuture()&&$j->lease_hash&&hash_equals($j->lease_hash,hash('sha256',$lease)),409);
  abort_unless(($completed&&$j->status==='completed')||($j->status==='processing'&&$j->lease_until?->isFuture()),409);
  return $j;
 }
 public function heartbeat(int $id,string $lease):array {
  return DB::transaction(function()use($id,$lease){$j=$this->locked($id,$lease);$j->update(['lease_until'=>now()->addSeconds((int)config('local-ai.lease_seconds',180))]);return ['saved'=>true];});
 }
 public function complete(int $id,string $lease,array $result,?int $elapsedMs=null):array {
  abort_if(strlen(json_encode($result,JSON_THROW_ON_ERROR))>200000,413);
  return DB::transaction(function()use($id,$lease,$result,$elapsedMs){
   $j=$this->locked($id,$lease,true);$hash=hash('sha256',json_encode($result,JSON_THROW_ON_ERROR));
   if($j->status==='completed'){abort_unless(hash_equals($j->completion_hash,$hash),409);return ['saved'=>true];}
   abort_unless(LocalAiSchema::valid($result,$j->payload['schema']),422,'Lokaal antwoord voldoet niet aan het schema.');
   $j->update(['status'=>'completed','result'=>$result,'completion_hash'=>$hash,'lease_until'=>null]);
   if(str_starts_with($j->request_key,NewsShadowReview::KEY_PREFIX))app(NewsShadowReview::class)->log($j,'completed',$elapsedMs,$result);
   if ($j->model===self::NEWS_MODEL) {
    app(NewsProductionLog::class)->record('ollama',[
     'article_id'=>$j->payload['article_id'],'job_id'=>$j->id,'model'=>$j->model,
     'status'=>'completed','extra_ms'=>$elapsedMs,'stage'=>\App\Support\LocalAiJobLabel::metadata($j->payload)['stage'],
    ]);
   }
   $this->logNewsRepair($j,$elapsedMs,is_string($result['review_note']??null)?$result['review_note']:null);
   return ['saved'=>true];
  });
 }
 public const CONTEXT_LIMIT = 'Lokale AI-opdracht mislukt: invoer overschrijdt de contextlimiet.';

 public function fail(int $id,string $lease,string $failureCode='worker_error',?int $elapsedMs=null):array {
  return DB::transaction(function()use($id,$lease,$failureCode,$elapsedMs){
   $j=$this->locked($id,$lease);
   $payload=$j->payload;
   $newsContextLimit=$failureCode==='context_limit' && ($payload['job_kind']??null)==='news';
   $shadow=str_starts_with($j->request_key,NewsShadowReview::KEY_PREFIX);
   $j->update(['status'=>$shadow || ($payload['job_kind']??null)==='news_repair' || $newsContextLimit || $j->claims>=(int)config('local-ai.max_claims',3)?'failed':'queued','available_at'=>now()->addMinutes(2),'lease_until'=>null,'lease_hash'=>null]
    + ['payload'=>array_merge($payload,['failure_code'=>$failureCode])]);
   if (($payload['job_kind']??null)==='news' && isset($payload['article_id'])) {
    app(NewsProductionLog::class)->record('ollama', [
     'article_id'=>$payload['article_id'],'job_id'=>$j->id,'status'=>$j->status,
     'attempts'=>$j->claims,'reason'=>$failureCode,
    ]);
   }
   if($shadow)app(NewsShadowReview::class)->log($j,'failed',$elapsedMs,reason:$failureCode);
   $this->logNewsRepair($j,$elapsedMs,$failureCode);
   return ['saved'=>true];
  });
 }

 private function logNewsRepair(LocalAiJob $job,?int $elapsedMs,?string $reason):void {
  $payload=$job->payload;
  if(($payload['job_kind']??null)!=='news_repair')return;
  $second=isset($payload['schema']['properties']['decision']);
  app(NewsProductionLog::class)->record($second?'herbeoordeling':'tekstherstel',[
   'article_id'=>$payload['article_id'],'job_id'=>$job->id,'model'=>$job->model,
   'status'=>$job->status,'extra_ms'=>$elapsedMs,'eerste_controle'=>$payload['data']['prior_review']??[],
   'reason'=>$reason,'decision'=>$second?($job->result['decision']??null):null,
  ]);
 }
}
