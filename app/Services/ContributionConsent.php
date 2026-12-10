<?php
namespace App\Services;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ContributionConsent {
 public const VERSION='2026-11-16';
 public const OPENAI_VERSION='openai-2026-12-10';
 public static function usesOpenAi():bool {
  return config('openai.enabled') && config('openai.community_enabled');
 }
 public static function validate(Request $r):void {
  $r->validate(['sensitive_content'=>'required|in:none,self','sensitive_consent'=>'accepted_if:sensitive_content,self']);
  if(self::usesOpenAi())$r->validate(['openai_consent'=>['required',\Illuminate\Validation\Rule::in([self::OPENAI_VERSION])]]);
 }
 public static function record(Request $r,string $kind,int $id,int $revision=1,string $visibility='public'):void {
  // The same contribution may be edited to remove sensitive data; consent records expire with it.
  DB::table('contribution_consents')->where('kind',$kind)->where('target_id',$id)->delete();
  if(self::usesOpenAi() || $r->input('sensitive_content')==='self')DB::table('contribution_consents')->insert(['user_id'=>$r->user()->id,'kind'=>$kind,'target_id'=>$id,'revision'=>$revision,'visibility'=>$visibility,'version'=>self::usesOpenAi()?self::OPENAI_VERSION:(in_array($kind,['moment','comment'],true)?'2026-11-17':self::VERSION),'created_at'=>now()]);
 }
 public static function permitsOpenAi(int $owner,array $subjects):bool {
  if(!$subjects)return false;
  foreach($subjects as $subject){
   if(!DB::table('contribution_consents')->where('user_id',$owner)->where('kind',$subject['kind'])->where('target_id',$subject['id'])
    ->where('revision',$subject['revision']??1)->where('version',self::OPENAI_VERSION)->exists())return false;
  }
  return true;
 }
}
