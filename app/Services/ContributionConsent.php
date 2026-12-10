<?php
namespace App\Services;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ContributionConsent {
 public const VERSION='2026-11-16';
 public const OPENAI_VERSION='openai-2026-12-10';
 public const GEMINI_VERSION='gemini-2026-12-10';
 public static function usesOpenAi():bool {
  return config('openai.enabled') && config('openai.community_enabled');
 }
 public static function cloudProvider():?string {
  if(self::usesOpenAi())return 'OpenAI';
  return config('news.gemini_enabled') && config('news.gemini_community_enabled')?'Gemini':null;
 }
 public static function cloudVersion():?string {
  return match(self::cloudProvider()){'OpenAI'=>self::OPENAI_VERSION,'Gemini'=>self::GEMINI_VERSION,default=>null};
 }
 public static function validate(Request $r):void {
  $r->validate(['sensitive_content'=>'required|in:none,self','sensitive_consent'=>'accepted_if:sensitive_content,self']);
  if($version=self::cloudVersion())$r->validate(['openai_consent'=>['required',\Illuminate\Validation\Rule::in([$version])]]);
 }
 public static function record(Request $r,string $kind,int $id,int $revision=1,string $visibility='public'):void {
  // The same contribution may be edited to remove sensitive data; consent records expire with it.
  DB::table('contribution_consents')->where('kind',$kind)->where('target_id',$id)->delete();
  $version=self::cloudVersion();
  if($version || $r->input('sensitive_content')==='self')DB::table('contribution_consents')->insert(['user_id'=>$r->user()->id,'kind'=>$kind,'target_id'=>$id,'revision'=>$revision,'visibility'=>$visibility,'version'=>$version??(in_array($kind,['moment','comment'],true)?'2026-11-17':self::VERSION),'created_at'=>now()]);
 }
 public static function permitsOpenAi(int $owner,array $subjects):bool {
  return self::permits($owner,$subjects,self::OPENAI_VERSION);
 }
 public static function permitsGemini(int $owner,array $subjects):bool {
  return self::permits($owner,$subjects,self::GEMINI_VERSION);
 }
 private static function permits(int $owner,array $subjects,string $version):bool {
  if(!$subjects)return false;
  foreach($subjects as $subject){
   if(!DB::table('contribution_consents')->where('user_id',$owner)->where('kind',$subject['kind'])->where('target_id',$subject['id'])
    ->where('revision',$subject['revision']??1)->where('version',$version)->exists())return false;
  }
  return true;
 }
}
