<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SiteMailPreferences
{
    public const OPTIONS = [
        'daily'=>['Elke dag drie lichtpuntjes in mijn inbox: het lichtpuntje van de dag, het meest gelezen en het artikel met de meeste lichtpuntjes.','Send me three bright spots each day: the daily pick, the most-read article and the most-loved article.'],
        'updates'=>['Houd me af en toe op de hoogte van nieuws en nieuwe functies van Jouw Lichtpuntjes.','Keep me posted occasionally about news and new features from Jouw Lichtpuntjes.'],
        'replies'=>['Mail me als iemand reageert op mijn verhaal, reactie of momentje.','Email me when someone replies to my story, comment or moment.'],
    ];

    public static function rules(): array
    {
        return ['site_mail'=>'sometimes|array:daily,updates,replies','site_mail.*'=>'accepted'];
    }

    public static function save(Request $request, User $user): void
    {
        $selected=$request->input('site_mail',[]);
        DB::transaction(function () use ($user, $selected) {
            $member=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $previous=$member->site_mail_preferences??[];
            if (!$selected && !$previous) return;
            $preferences=['locale'=>app()->getLocale()==='en'?'en':'nl'];
            $preferences['dismissed']=$previous['dismissed']??[];
            foreach (array_keys(self::OPTIONS) as $kind) {
                if (isset($selected[$kind])) $preferences[$kind]=$previous[$kind]??now()->toIso8601String();
                elseif (isset($previous[$kind])) $preferences['dismissed'][$kind]=true;
            }
            $member->forceFill(['site_mail_preferences'=>$preferences])->save();
        });
    }

    public static function showPrompt(?User $user, string $kind): bool
    {
        return $user && !$user->is_suspended
            && empty($user->site_mail_preferences[$kind])
            && empty($user->site_mail_preferences['dismissed'][$kind]);
    }
}
