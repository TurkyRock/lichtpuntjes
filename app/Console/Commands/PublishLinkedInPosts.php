<?php
namespace App\Console\Commands;

use App\Models\{SocialDelivery, SocialPublication};
use App\Services\Social\{Planner, PostImage};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Http};
use RuntimeException;

class PublishLinkedInPosts extends Command
{
    protected $signature = 'social:publish-linkedin';
    protected $description = 'Publiceer de drie dagselecties op de LinkedIn-bedrijfspagina';

    public function handle(Planner $planner, PostImage $images): int
    {
        $config = config('social-publishing.linkedin');
        if (!$config['enabled']) return self::SUCCESS;
        if (!$config['token'] || !ctype_digit((string) $config['organization']) || !preg_match('/^\d{6}$/D',$config['version'])) {
            $this->error('LinkedIn: organisatie, toegangstoken of API-versie ontbreekt of is ongeldig.');
            return self::FAILURE;
        }
        $day = $planner->day()->toDateString();
        $exit = self::SUCCESS;
        foreach (['daily','reads','likes'] as $kind) {
            if (now()->lt($planner->due($day,$kind))) continue;
            try {
                $post = SocialPublication::whereDate('edition_date',$day)->where('kind',$kind)->first();
                if (!$post?->first_shared_at && !$post?->deliveries()->whereIn('status',['sending','verify'])->exists()) {
                    $post = $planner->prepare($day,$kind);
                }
                if ($post && $planner->usable($post->article)) $this->send($post,$images,$config);
            } catch (\Throwable $error) {
                $this->warn($kind.': '.(($error instanceof RuntimeException && str_starts_with($error->getMessage(),'LinkedIn'))?$error->getMessage():class_basename($error)));
                $exit = self::FAILURE;
            }
        }
        return $exit;
    }

    private function send(SocialPublication $post, PostImage $images, array $config): void
    {
        $delivery = $post->deliveries()->where('channel','linkedin')->firstOrFail();
        $blocked = ['published','sending','verify'];
        if (in_array($delivery->status,$blocked,true)) return;
        $author = 'urn:li:organization:'.$config['organization'];
        $request = fn()=>Http::withToken($config['token'])->withHeaders(['LinkedIn-Version'=>$config['version'],
            'X-Restli-Protocol-Version'=>'2.0.0'])->withoutRedirecting()->connectTimeout(5)->timeout(20);
        $bytes = $images->render($post->article,'linkedin',$post->kind,$post->snapshot);
        $image = $request()->post('https://api.linkedin.com/rest/images?action=initializeUpload',['initializeUploadRequest'=>['owner'=>$author]]);
        if (!$image->successful()) throw new RuntimeException('LinkedIn beeldregistratie: HTTP '.$image->status());
        $upload = (string) $image->json('value.uploadUrl');
        $id = (string) $image->json('value.image');
        $url = parse_url($upload);
        if (($url['scheme']??'')!=='https' || ($url['host']??'')!=='www.linkedin.com' || isset($url['user']) || isset($url['pass']) || isset($url['port']) || !str_starts_with($url['path']??'','/dms-uploads/') || !preg_match('/^urn:li:image:[a-zA-Z0-9_-]+$/D',$id)) {
            throw new RuntimeException('LinkedIn gaf geen toegestane beeldopdracht terug.');
        }
        $result = $request()->withBody($bytes,'image/jpeg')->put($upload);
        if (!$result->successful()) throw new RuntimeException('LinkedIn beeldupload: HTTP '.$result->status());
        $intro = match($post->kind){'daily'=>'Dit is het lichtpuntje van de dag!', 'reads'=>'Dit lichtpuntje werd vandaag veel gelezen!',default=>'Dit lichtpuntje kreeg vandaag veel hartjes!'};
        $caption = $intro."\n\n".$post->snapshot['title']."\n\nOntdek nog meer lichtpuntjes → https://jouwlichtpuntjes.nl/";
        // Claim the send before contacting LinkedIn. An uncertain send stays blocked for review.
        $claim = DB::transaction(function () use ($post,$delivery,$blocked) {
            $current = SocialPublication::whereKey($post->id)->lockForUpdate()->firstOrFail();
            return $current->article_id === $post->article_id && SocialDelivery::whereKey($delivery->id)->whereNotIn('status',$blocked)->update(['status'=>'sending']);
        });
        if (!$claim) return;
        $response = $request()->post('https://api.linkedin.com/rest/posts',[
            'author'=>$author,'commentary'=>$caption,'visibility'=>'PUBLIC','lifecycleState'=>'PUBLISHED',
            'distribution'=>['feedDistribution'=>'MAIN_FEED','targetEntities'=>[],'thirdPartyDistributionChannels'=>[]],
            'content'=>['media'=>['id'=>$id,'altText'=>'Illustratie bij '.$post->snapshot['title']]],'isReshareDisabledByAuthor'=>false,
        ]);
        $urn = $response->header('x-restli-id');
        if ($response->status()!==201 || !preg_match('/^urn:li:(share|ugcPost):[0-9]+$/D',(string)$urn)) {
            $delivery->update(['status'=>in_array($response->status(),[400,401,403,422,429],true)?'failed':'verify']);
            throw new RuntimeException('LinkedIn publicatie: HTTP '.$response->status());
        }
        DB::transaction(function () use ($delivery,$post,$urn) {
            $delivery->update(['status'=>'published','source'=>'api','published_at'=>now(),'external_url'=>'https://www.linkedin.com/feed/update/'.$urn.'/']);
            $post->update(['first_shared_at'=>$post->first_shared_at??now(),'status'=>'partial']);
        });
        $this->info($post->kind.' gepubliceerd op LinkedIn.');
    }
}
