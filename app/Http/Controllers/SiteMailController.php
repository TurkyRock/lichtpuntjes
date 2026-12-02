<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\SiteMailPreferences;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SiteMailController extends Controller
{
    public function preferences(Request $request)
    {
        return view('community.site-mail-settings',['member'=>$request->user()]);
    }

    public function save(Request $request)
    {
        $request->validate(SiteMailPreferences::rules());
        SiteMailPreferences::save($request,$request->user());
        return back()->with('status',app()->getLocale()==='en'?'Email preferences saved.':'Je mailvoorkeuren zijn opgeslagen.');
    }

    public function prompt(Request $request, string $kind)
    {
        $choice=$request->validate(['choice'=>'required|in:subscribe,dismiss'])['choice'];
        DB::transaction(function () use ($request, $kind, $choice) {
            $user=User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $preferences=$user->site_mail_preferences??[];
            if ($choice==='subscribe') {
                $preferences[$kind]??=now()->toIso8601String();
                $preferences['locale']=app()->getLocale()==='en'?'en':'nl';
            } else {
                $preferences['dismissed'][$kind]=true;
            }
            $user->forceFill(['site_mail_preferences'=>$preferences])->save();
        });
        if ($request->expectsJson()) return response()->noContent();
        return back();
    }

    public function unsubscribe(Request $request, User $user, string $kind)
    {
        abort_unless(isset(SiteMailPreferences::OPTIONS[$kind]),404);
        $preferences=$user->site_mail_preferences??[];
        $locale=$preferences['locale']??'nl';
        app()->setLocale($locale);
        if ($request->isMethod('POST')) {
            DB::transaction(function () use ($user, $kind) {
                $member=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                $preferences=$member->site_mail_preferences??[];
                unset($preferences[$kind]);
                $preferences['dismissed'][$kind]=true;
                $member->forceFill(['site_mail_preferences'=>$preferences])->save();
            });
        }
        return response()->view('community.site-mail-unsubscribe',['done'=>$request->isMethod('POST'),'kind'=>$kind])
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
}
