<?php
namespace App\Services;
use App\Models\{Article,Comment,MomentReply,PositiveMoment,User};
use App\Support\ReplyNotifications;
use Illuminate\Support\Facades\DB;
class CommentConversations
{
 public function root(Comment $comment):Comment {
  $seen=[];$current=$comment;
  while($current->parent_id){abort_if(isset($seen[$current->id])||count($seen)>100,422,'Dit gesprek is niet beschikbaar.');$seen[$current->id]=true;$parent=Comment::find($current->parent_id);if(!$parent||$parent->article_id!==$comment->article_id)break;$current=$parent;}
  return $current;
 }
 public function page(User $user){
  $roots=Comment::where(fn($q)=>$q->where('user_id',$user->id)->orWhereIn('id',ReplyNotifications::comments($user)->select('id')));
  $articles=Article::query()->where(fn($q)=>$q
   ->whereIn('id',(clone $roots)->select('article_id'))
   ->orWhere(fn($own)=>$own->where('origin','community')->where('author_id',$user->id)->where('status','published')))
   ->addSelect(['last_comment_at'=>(clone $roots)->whereColumn('comments.article_id','articles.id')
    ->reorder()->selectRaw('MAX(comments.created_at)')])
   ->orderByRaw('COALESCE(last_comment_at, articles.published_at, articles.created_at) DESC')->orderByDesc('id')
   ->paginate(6)->withQueryString()->appends(['section'=>'comments','lang'=>app()->getLocale()]);
  $ids=$articles->getCollection()->modelKeys();
  $visible=fn($q)=>$q->where(fn($q)=>$q->where('user_id',$user->id)->orWhere(fn($q)=>$q->visible()));
  $hearts=fn($q)=>$q->where('users.is_suspended',false);
  $threads=Comment::whereIn('article_id',$ids)->whereIn('id',(clone $roots)->whereIn('article_id',$ids)->selectRaw('COALESCE(thread_root_id,id)'))
   ->with(['user.profilePhoto','threadReplies'=>function($q)use($visible,$hearts,$user){$visible($q);$q->with('user.profilePhoto')->withCount(['hearts'=>$hearts])->withExists(['hearts as hearted'=>fn($q)=>$q->where('users.id',$user->id)])->oldest('id');}])
   ->withCount(['hearts'=>$hearts])->withExists(['hearts as hearted'=>fn($q)=>$q->where('users.id',$user->id)])
   ->latest('id')->get()->groupBy('article_id');
  $articleHearts=$this->articleHearts($user)->whereIn('h.article_id',$ids)->groupBy('h.article_id')->selectRaw('h.article_id, COUNT(*) AS total')->pluck('total','article_id');
  $commentHearts=$this->commentHearts($user)->whereIn('c.article_id',$ids)->groupBy('c.article_id')->selectRaw('c.article_id, COUNT(*) AS total')->pluck('total','article_id');
  $availableIds=Article::visible()->whereKey($ids)->pluck('id')->all();
  return compact('articles','threads','articleHearts','commentHearts','availableIds');
 }
 public function moments(User $user){
  $replies=ReplyNotifications::moments($user);
  $moments=PositiveMoment::publicVisible()->where('user_id',$user->id)
   ->where(fn($q)=>$q->whereIn('id',(clone $replies)->select('moment_id'))->orWhereHas('hearts',fn($q)=>$q->where('users.is_suspended',false)))
   ->withCount(['hearts'=>fn($q)=>$q->where('users.is_suspended',false)])
   ->latest('moment_date')->latest('id')->paginate(6,['*'],'moments_page')->withQueryString();
  return ['items'=>$moments,'replies'=>$replies->whereIn('moment_id',$moments->getCollection()->modelKeys())->with('user')->latest('approved_at')->get()->groupBy('moment_id')];
 }
 private function commentHearts(User $user){
  return DB::table('comment_hearts as h')->join('comments as c','c.id','=','h.comment_id')->join('users as u','u.id','=','h.user_id')->where('c.user_id',$user->id)->where('c.status','approved')->where('u.is_suspended',false);
 }
 private function articleHearts(User $user){
  return DB::table('user_article_likes as h')->join('articles as a','a.id','=','h.article_id')->join('users as u','u.id','=','h.user_id')->where('a.author_id',$user->id)->where('a.origin','community')->where('a.status','published')->where('u.is_suspended',false);
 }
 public function receivedHearts(User $user,int $commentHearts):int {
  $momentHearts=DB::table('moment_hearts as h')->join('users as u','u.id','=','h.user_id')->where('u.is_suspended',false)
   ->whereIn('h.moment_id',PositiveMoment::publicVisible()->where('user_id',$user->id)->select('id'))->count();
  return $commentHearts+$this->articleHearts($user)->count()+$momentHearts;
 }
 public function totals(User $user):array {
  return [
   'hearts'=>$this->commentHearts($user)->count(),
   'replies'=>Comment::visible()->where('user_id','!=',$user->id)->whereHas('parent',fn($q)=>$q->where('user_id',$user->id))->count(),
  ];
 }
}
