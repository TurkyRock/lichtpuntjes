<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
use RuntimeException;
class GeminiJson {
 public function ask(string $system,array $data,array $schema,?array $image=null,array $jobContext=[]):array {
  if(config('openai.enabled') || config('news.gemini_enabled')){
   if(($jobContext['kind']??null)==='story' && isset($jobContext['article_id'])){
    $story=\App\Models\LightspotSubmission::where('article_id',$jobContext['article_id'])->first(['id','user_id','revision']);
    $data['__privacy_owner_id']=$story?->user_id;
    $data['__privacy_subjects']=$story?[['kind'=>'story','id'=>$story->id,'revision'=>$story->revision]]:[];
   }
   if(config('openai.enabled'))return app(OpenAiJson::class)->ask($system,$data,$schema,$image);
   if(array_key_exists('__privacy_owner_id',$data)){
    if(!config('news.gemini_community_enabled') || !ContributionConsent::permitsGemini((int)$data['__privacy_owner_id'],$data['__privacy_subjects']??[]))
     throw new AiWaitException(now()->toImmutable()->addDay(),'community_gemini_consent_required');
   }
   return $this->geminiWithFallback($system,$data,$schema,$image,$jobContext);
  }
  if(config('local-ai.enabled'))return app(LocalAi::class)->ask($system,$data,$schema,$image,$jobContext['kind']??null,$jobContext['article_id']??null);
  if(config('privacy.local_ai_only')&&!app()->environment('testing'))throw new NewsServiceException('Alleen lokale AI is toegestaan. Zet LOCAL_AI_ENABLED aan; er wordt niets naar Gemini gestuurd.');
  app(AiAvailability::class)->check();
  return $this->request($system,$data,$schema,$image);
 }
 public function rewritePublicNews(string $system,string $title,string $description,array $schema):array {
  if(config('news.gemini_enabled'))return $this->geminiWithFallback($system,['title'=>$title,'description'=>$description],$schema);
  return $this->request($system,['title'=>$title,'description'=>$description],$schema,null);
 }
 public function auditPublicNews(string $system,array $data,array $schema):array {
  if(config('news.gemini_enabled'))return $this->geminiWithFallback($system,$data,$schema);
  app(AiAvailability::class)->check();
  return $this->request($system,$data,$schema,null);
 }
 private function geminiWithFallback(string $system,array $data,array $schema,?array $image=null,array $jobContext=[]):array {
  $availability=app(AiAvailability::class);
  try {
   $availability->check(allowGeminiFallback:false);
   $cloudData=array_diff_key($data,array_flip(['__privacy_owner_id','__privacy_related_user_ids','__privacy_subjects']));
   return $this->request($system,$cloudData,$schema,$image);
  } catch(AiWaitException $e) {
   if(!$availability->canUseGeminiFallback($e))throw $e;
   return app(LocalAi::class)->askOnLaptop($system,$data,$schema,$image,$jobContext['kind']??null,$jobContext['article_id']??null);
  }
 }
 private function request(string $system,array $data,array $schema,?array $image):array {
  if(config('openai.enabled'))return app(OpenAiJson::class)->ask($system,$data,$schema,$image);
  if(!config('news.gemini_enabled'))throw new NewsServiceException('Gemini is uitgeschakeld.');
  $key=config('news.gemini_key');$model=config('news.gemini_model');
  if(!$key||!preg_match('~^[a-zA-Z0-9._-]+$~',(string)$model))throw new NewsServiceException('AI-configuratie ontbreekt: controleer GEMINI_API_KEY en GEMINI_MODEL.');
  $parts=[['text'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
  if($image!==null)$parts[]=['inlineData'=>['mimeType'=>$image['mime'],'data'=>base64_encode($image['bytes'])]];
  try{$r=Http::withOptions(['allow_redirects'=>false])->withHeaders(['x-goog-api-key'=>$key])->connectTimeout(8)->timeout(30)->post('https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent',[
   'systemInstruction'=>['parts'=>[['text'=>$system]]],'contents'=>[['role'=>'user','parts'=>$parts]],
   'generationConfig'=>['temperature'=>0.1,'responseMimeType'=>'application/json','responseSchema'=>$schema],
  ]);}catch(\Illuminate\Http\Client\ConnectionException $e){throw app(AiAvailability::class)->pause(503,[]);}
  if(!$r->successful()){
   if(in_array($r->status(),[429,500,502,503,504],true))throw app(AiAvailability::class)->pause($r->status(),$r->json()??[],$r->header('Retry-After'));
   $hint=match($r->status()){400=>'ongeldig verzoek of modelconfiguratie',401,403=>'sleutel ongeldig of geen toegang',404=>'model niet gevonden',429=>'quota of snelheidslimiet bereikt',default=>'provider tijdelijk niet beschikbaar'};
   throw new NewsServiceException('Gemini HTTP '.$r->status().' ('.$hint.').');
  }
  if(!$r->successful()||$r->json('candidates.0.finishReason')!=='STOP')throw new NewsServiceException('Gemini leverde geen volledig antwoord; mogelijk blokkade of uitvoerlimiet.');
  $text=collect($r->json('candidates.0.content.parts',[]))->filter(fn($p)=>empty($p['thought']))->pluck('text')->implode('');
  try{$result=json_decode($text,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new NewsServiceException('Gemini gaf ongeldige JSON.',0,$e);}if(!is_array($result))throw new NewsServiceException('Gemini gaf geen JSON-object.');return $result;
 }
}
