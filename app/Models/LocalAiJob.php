<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LocalAiJob extends Model {
 public function scopeShadow($query, bool $shadow = true) {
  return $query->where('request_key',$shadow?'like':'not like',\App\Services\NewsShadowReview::KEY_PREFIX.'%');
 }
 protected $guarded=['id'];
 protected $hidden=['request_key','payload','result','lease_hash','completion_hash'];
 public static function failureDetails(): array {
  $jobs=static::shadow(false)->where('status','failed')->where('expires_at','>',now())->orderBy('id')->get();
  $historical=[];
  foreach($jobs->filter(fn(self $job)=>!isset($job->payload['failure_code']))->map(fn(self $job)=>$job->updated_at?->copy()->timezone('Europe/Amsterdam')->toDateString())->filter()->unique() as $date){
   $path=app(\App\Services\NewsProductionLog::class)->path($date);
   if(!is_readable($path))continue;
   $file=new \SplFileObject($path);
   foreach($file as $line){
    $entry=json_decode($line,true);
    if(($entry['status']??null)==='failed' && isset($entry['job_id'],$entry['reason']) && in_array($entry['event']??null,['ollama','tekstherstel','herbeoordeling'],true)){
     $historical[$entry['job_id']]=$entry['reason'];
    }
   }
  }
  return $jobs->map(function(self $job) use ($historical){
   $payload=$job->payload;
   $kind=$payload['job_kind']??null;
   return ['id'=>$job->id,'article_id'=>in_array($kind,['news','news_repair'],true)?($payload['article_id']??null):null,
    'claims'=>$job->claims,'reason'=>match($payload['failure_code']??$historical[$job->id]??null){
     'context_limit'=>'Contextlimiet overschreden',
     'invalid_output'=>'Ollama gaf geen antwoord in het vereiste formaat',
     'worker_error'=>'Worker kon de opdracht technisch niet afronden',
     'lease_expired'=>'Poginglimiet bereikt nadat de verwerkingstijd verliep',
     default=>'Technische oorzaak niet opgeslagen bij deze opdracht',
    }];
  })->all();
 }
 protected function casts():array{return ['payload'=>'encrypted:array','result'=>'encrypted:array','expires_at'=>'datetime','available_at'=>'datetime','lease_until'=>'datetime','claims'=>'integer'];}
}
