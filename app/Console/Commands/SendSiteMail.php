<?php

namespace App\Console\Commands;

use App\Mail\SiteMail;
use App\Models\{Article, User};
use App\Support\{ReplyNotifications, StorySeo};
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Log, Mail, URL};

class SendSiteMail extends Command
{
    protected $signature = 'site:mail {kind : daily, replies of updates} {--send : Verstuur de mails} {--subject= : Onderwerp voor een site-update} {--message= : Tekst voor een site-update}';
    protected $description = 'Bekijk of verstuur optionele e-mails van Jouw Lichtpuntjes';

    public function handle(): int
    {
        $kind=$this->argument('kind');
        if (!in_array($kind,['daily','replies','updates'],true)) return self::INVALID;
        $send=$this->option('send');
        if ($send && !config('site-mail.enabled')) {
            $this->warn('Optionele site-e-mail staat uit.');
            return self::SUCCESS;
        }
        $subject=trim((string)$this->option('subject'));
        $message=trim((string)$this->option('message'));
        if ($kind==='updates' && (!$subject || !$message || mb_strlen($subject)>120 || mb_strlen($message)>4000)) {
            $this->error('Geef een onderwerp van maximaal 120 tekens en een bericht van maximaal 4000 tekens op.');
            return self::INVALID;
        }
        $date=CarbonImmutable::now(config('site-mail.timezone'));
        $edition=$kind.':'.($kind==='updates'?hash('sha256',$subject."\n".$message):$date->toDateString());
        $stories=$kind==='daily'?$this->dailyStories($date):[];
        $count=0;
        User::query()->where('is_suspended',false)->whereNotNull('email_verified_at')
            ->whereNotNull('site_mail_preferences->'.$kind)->eachById(function(User $user)use($kind,$date,$edition,$stories,$subject,$message,$send,&$count){
                $preferences=$user->site_mail_preferences??[];
                if (empty($preferences[$kind])) return;
                $language=($preferences['locale']??'nl')==='en'?'en':'nl';
                $en=$language==='en';
                $items=match($kind) {
                    'daily'=>array_map(fn($item)=>$this->link($item['article'],$item['label'][$en?1:0],$language),$stories),
                    'replies'=>$this->replyLinks($user,$date,CarbonImmutable::parse($preferences[$kind]),$language),
                    default=>[],
                };
                if (!$items && $kind!=='updates') return;
                if (!$send) { $count++; return; }
                if (!DB::table('site_mail_deliveries')->insertOrIgnore(['user_id'=>$user->id,'edition'=>$edition])) return;
                [$heading,$intro]=match($kind) {
                    'daily'=>$en?['Your daily bright spots','Here are today’s highlights from Jouw Lichtpuntjes.']:['Jouw dagelijkse lichtpuntjes','Dit viel vandaag op bij Jouw Lichtpuntjes.'],
                    'replies'=>$en?['New replies for you','There are new replies for you on Jouw Lichtpuntjes.']:['Nieuwe reacties voor jou','Er staan nieuwe reacties voor je klaar op Jouw Lichtpuntjes.'],
                    default=>[$subject,$message],
                };
                try {
                    Mail::to($user->email)->send(new SiteMail($heading,$intro,$items,$language,
                        URL::signedRoute('site-mail.unsubscribe',['user'=>$user->id,'kind'=>$kind]),
                        StorySeo::absolute('/profiel/mail?lang='.$language)));
                    $count++;
                } catch (\Exception $error) {
                    Log::warning('Site mail delivery needs review',['user_id'=>$user->id,'edition'=>$edition,'exception'=>get_class($error)]);
                }
            });
        $this->info(($send?'Verstuurd: ':'Ontvangers met passende inhoud: ').$count);
        return self::SUCCESS;
    }

    private function dailyStories(CarbonImmutable $date): array
    {
        $result=[];
        $id=DB::table('daily_spotlights')->where('edition_date',$date->toDateString())->value('article_id');
        if ($id && ($article=Article::visible()->find($id)) && StorySeo::readable($article)) {
            $result[]=['label'=>['Lichtpuntje van de dag','Bright spot of the day'],'article'=>$article];
        }
        $reads=DB::table('article_reads')->where('read_date',$date->toDateString());
        $hearts=DB::table('user_article_likes')->whereBetween('created_at',[$date->startOfDay()->utc(),$date->utc()])
            ->whereIn('user_id',User::where('is_suspended',false)->select('id'));
        foreach ([[$reads,['Meest gelezen','Most read']],[$hearts,['Meeste lichtpuntjes','Most bright points']]] as [$events,$label]) {
            $rank=$events->select('article_id')->selectRaw('COUNT(*) AS total')->groupBy('article_id');
            $ranked=Article::visible()->joinSub($rank,'mail_rank',fn($join)=>$join->on('articles.id','=','mail_rank.article_id'))
                ->orderByDesc('mail_rank.total')->orderByDesc('articles.id')->select('articles.*')->limit(10)->get();
            $article=$ranked->first(fn(Article $candidate)=>StorySeo::readable($candidate));
            if ($article) $result[]=['label'=>$label,'article'=>$article];
        }
        return $result;
    }

    private function replyLinks(User $user, CarbonImmutable $date, CarbonImmutable $consentedAt, string $locale): array
    {
        $end=$date->setTime(18,0);
        if ($date->lt($end)) return [];
        $start=$end->subDay()->gt($consentedAt)?$end->subDay():$consentedAt;
        $comments=ReplyNotifications::comments($user)
            ->where('approved_at','>=',$start->utc())->where('approved_at','<',$end->utc())
            ->with('article')->latest('approved_at')->limit(40)->get();
        $stories=$comments->pluck('article')->unique('id')->filter(fn(Article $article)=>StorySeo::readable($article))->take(10)
            ->map(fn(Article $article)=>$this->link($article,$locale==='en'?'New reply':'Nieuwe reactie',$locale,'#comments'))->values();
        $moments=ReplyNotifications::moments($user)
            ->where('approved_at','>=',$start->utc())->where('approved_at','<',$end->utc())
            ->latest('approved_at')->limit(40)->pluck('moment_id')->unique()->take(10);
        return $stories->concat($moments->map(fn($id)=>[
            'label'=>$locale==='en'?'Reply to a moment':'Reactie op een momentje',
            'title'=>$locale==='en'?'View the replies to your moment':'Bekijk de reacties op je momentje',
            'url'=>StorySeo::absolute('/momentjes/'.$id.'/reacties?lang='.$locale.'#reacties'),
        ]))->values()->all();
    }

    private function link(Article $article,string $label,string $locale,string $fragment=''): array
    {
        return ['label'=>$label,'title'=>$article->{$locale}['title'],'url'=>StorySeo::absolute(StorySeo::path($article,$locale).$fragment)];
    }
}
