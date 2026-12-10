<?php
namespace App\Services;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
class AiAvailability {
 private function key():string{return config('openai.enabled')?'openai:'.config('openai.model'):'gemini:'.config('news.gemini_model');}
 public function newsTextRetryAt():?CarbonImmutable {
  if(config('news.use_local_text_ai')&&!config('openai.enabled')&&!config('news.gemini_enabled'))return null;
  if($this->usingGeminiFallback())return null;
  $retry=Cache::get('news-text-retry:'.$this->key());
  return is_string($retry)&&CarbonImmutable::parse($retry)->isFuture()?CarbonImmutable::parse($retry):null;
 }
 public function deferNewsText(GeminiTemporaryException $error):CarbonImmutable {
  $retry=$error instanceof AiWaitException?$error->retryAt:CarbonImmutable::now('UTC')->addMinutes(2);
  Cache::put('news-text-retry:'.$this->key(),$retry->toIso8601String(),$retry);
  return $retry;
 }
 public function check(bool $allowGeminiFallback=true):void {
  if(config('local-ai.enabled')&&!config('news.gemini_enabled'))return;
  if($pause=$this->activePause()){
   if($allowGeminiFallback && $this->canUseGeminiFallback($pause))return;
   throw $pause;
  }
 }
 public function usingGeminiFallback():bool {
  return $this->canUseGeminiFallback($this->activePause());
 }
 public function canUseGeminiFallback(?AiWaitException $pause):bool {
  return $pause?->reason==='daily_quota' && !config('openai.enabled') && config('news.gemini_enabled') && config('local-ai.enabled');
 }
 public function activePause():?AiWaitException {
  $row=DB::table('ai_service_pauses')->where('service',$this->key())->first();
  if(!$row)return null;
  $retry=CarbonImmutable::parse($row->retry_at,'UTC');
  return $retry->isFuture()?new AiWaitException($retry,$row->reason):null;
 }
 public function pause(int $status,array $body,?string $retryHeader=null):AiWaitException {
  // A 429 may be a minute limit. Only explicit daily quota evidence waits for reset.
  $details=$body['error']['details']??[];$daily=false;$delay=120;
  foreach($details as $detail){
   foreach($detail['violations']??[] as $v)if(preg_match('/perday|per_day|daily/i',($v['quotaId']??'').' '.($v['quotaMetric']??'')))$daily=true;
   if(preg_match('/^(\d+(?:\.\d+)?)s$/',(string)($detail['retryDelay']??''),$m))$delay=max($delay,(int)ceil((float)$m[1]));
  }
  if(is_string($retryHeader)&&ctype_digit($retryHeader))$delay=max($delay,(int)$retryHeader);
  $at=$daily?CarbonImmutable::now('America/Los_Angeles')->addDay()->startOfDay()->addMinutes(5)->utc():CarbonImmutable::now('UTC')->addSeconds(min(3600,$delay));
  $reason=$daily?'daily_quota':($status===429?'rate_limit':'unavailable');
  DB::transaction(function()use(&$at,&$reason){
   DB::table('ai_service_pauses')->insertOrIgnore(['service'=>$this->key(),'reason'=>$reason,'retry_at'=>$at,'created_at'=>now(),'updated_at'=>now()]);
   $old=DB::table('ai_service_pauses')->where('service',$this->key())->lockForUpdate()->first();
   if($old&&CarbonImmutable::parse($old->retry_at,'UTC')->greaterThan($at)){$at=CarbonImmutable::parse($old->retry_at,'UTC');$reason=$old->reason;}
   DB::table('ai_service_pauses')->where('service',$this->key())->update(['reason'=>$reason,'retry_at'=>$at,'updated_at'=>now()]);
  });
  return new AiWaitException($at,$reason);
 }
 public function defer($record,AiWaitException $e):void {$record->update(['ai_retry_at'=>$e->retryAt,'ai_wait_reason'=>$e->reason]);}
}
