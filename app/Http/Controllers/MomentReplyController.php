<?php

namespace App\Http\Controllers;

use App\Models\{MomentReply, PositiveMoment};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MomentReplyController extends Controller
{
    public function show(PositiveMoment $moment)
    {
        $moment=PositiveMoment::publicVisible()->with('user')->findOrFail($moment->id);
        $replies=MomentReply::visible()->where('moment_id',$moment->id)->with('user')->latest('id')->paginate(15);
        return view('community.moment-replies',compact('moment','replies'));
    }

    public function store(Request $request, PositiveMoment $moment)
    {
        abort_unless($request->user()->community_accepted_at,403);
        $input=$request->validate(['body'=>'required|string|min:3|max:500','website'=>'prohibited']);
        DB::transaction(function()use($request,$moment,$input){
            $public=PositiveMoment::publicVisible()->lockForUpdate()->findOrFail($moment->id);
            MomentReply::create(['moment_id'=>$public->id,'user_id'=>$request->user()->id,'body'=>trim($input['body'])]);
        });
        return back()->with('status',app()->getLocale()==='en'?'Your reply is awaiting review.':'Je reactie wacht op goedkeuring.');
    }

    public function admin()
    {
        $replies=MomentReply::whereHas('moment',fn($moment)=>$moment->publicVisible())
            ->whereIn('status',['pending','approved'])
            ->with(['moment','user'])->orderByRaw("CASE WHEN status='pending' THEN 0 ELSE 1 END")->latest('id')->paginate(20);
        return view('community.moment-replies-admin',compact('replies'));
    }

    public function moderate(Request $request, MomentReply $reply)
    {
        $input=$request->validate(['decision'=>'required|in:approved,rejected']);
        DB::transaction(function()use($reply,$input){
            $reply=MomentReply::lockForUpdate()->findOrFail($reply->id);
            abort_unless(PositiveMoment::publicVisible()->whereKey($reply->moment_id)->exists(),404);
            abort_if($input['decision']==='approved' && $reply->user->is_suspended,422);
            if ($reply->status!==$input['decision']) {
                $reply->update(['status'=>$input['decision'],'approved_at'=>$input['decision']==='approved'?now():null]);
            }
        });
        return back()->with('status',app()->getLocale()==='en'?'Decision saved.':'Beslissing opgeslagen.');
    }
}
