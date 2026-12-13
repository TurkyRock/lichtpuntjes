@php
 $storyText=$seoStory[$locale]; $own=$seoArticle->origin==='community'; $en=$locale==='en';
 $hasPhoto=\App\Support\StorySeo::safeUrl($seoArticle->photo['url']??null);
 $isLiked=(bool)($seoStory['liked']??false);
@endphp
<div class="newspaper-story" data-newspaper-story>
<article class="newspaper-article">
<nav class="story-breadcrumb" aria-label="{{ $en?'Breadcrumb':'Kruimelpad' }}"><a data-story-back href="{{ \App\Support\StorySeo::home($locale) }}">← {{ $en?'Back to bright spots':'Terug naar lichtpuntjes' }}</a><span class="newspaper-topic">@unless($own)<span class="newspaper-summary-label">{{ ($seoArticle->source_attribution['editorial_format']??null)==='background' ? ($en?'Background · AI-generated summary':'Achtergrond · AI-samenvatting') : ($en?'AI-generated summary':'AI-samenvatting') }}</span>@endunless<a class="news-category" href="{{ \App\Support\StorySeo::home($locale,$category) }}">{{ \App\Support\StorySeo::CATEGORIES[$category][$en?1:0] }}</a></span></nav>
@if($hasPhoto)
<figure class="article-photo newspaper-photo"><img src="{{ $seoArticle->photo['url'] }}" alt="{{ $seoArticle->photo['description']??$storyText['title'] }}" width="1024" height="576" fetchpriority="high" decoding="async" data-article-photo>
@if($seoArticle->photo['generated']??false)
<div class="newspaper-photo-label">@include('shared.ai-image-label',['generated'=>true])</div>
@endif
</figure>
@endif
<h1 class="newspaper-title" id="articleTitle">{{ $storyText['title'] }}</h1>
@if($seoArticle->story_places)<p class="meta">{{ $en?'Story location: ':'Dit verhaal speelt in: ' }}{{ implode(' · ',array_map(fn($place)=>mb_convert_case($place,MB_CASE_TITLE,'UTF-8'),$seoArticle->story_places)) }}</p>@endif
<div class="newspaper-copy">
@foreach($storyText['body'] as $paragraph)@if(isset($seoStory['summary_headings'][$locale][$loop->index]))<h2>{{ $seoStory['summary_headings'][$locale][$loop->index] }}</h2>@endif<p>{{ $paragraph }}</p>@endforeach
@foreach($storyText['explanations'] ?? [] as $note)<p><em>* {{ $note['term'] }} — {{ $note['explanation'] }}</em></p>@endforeach
@if(!$own && \App\Support\StorySeo::safeUrl($seoArticle->source_url))<div class="sourcebox"><a class="primary" href="{{ $seoArticle->source_url }}" target="_blank" rel="noopener noreferrer">{{ $en?'Read more at the source ↗':'Lees verder bij de bron ↗' }}</a><span class="sourcebox-name">{{ $en?'Source: ':'Bron: ' }}{{ $seoArticle->source_name }}</span></div>@endif
</div>
@if(in_array((string)$seoArticle->id,$featuredMailIds??[],true))
@include('shared.site-mail-prompt',['mailKind'=>'daily'])
@endif
<div class="newspaper-ribbon" id="article-heart">
<p data-article-notice role="status">{{ session('article_heart_status')==='given'?($en?'Bright point given':'Lichtpuntje gegeven'):(session('article_heart_status')==='rules'?($en?'Accept the community rules in your account to give a bright point.':'Bevestig de huisregels in je profiel om een lichtpuntje te geven.'):'') }}</p><div class="newspaper-engagement" data-engagement="{{ $seoArticle->id }}">
<div class="heart-names-anchor"><form method="post" action="/news/{{ $seoArticle->id }}/{{ auth()->check()?'like':'heart-login' }}?lang={{ $locale }}">
@csrf
<input type="hidden" name="liked" value="{{ $isLiked?'0':'1' }}"><button type="submit" class="like-button newspaper-like" data-newspaper-like data-like="{{ $seoArticle->id }}" aria-pressed="{{ $isLiked?'true':'false' }}" aria-label="{{ $isLiked?($en?'Take back bright point':'Lichtpuntje verwijderen'):($en?'Give a bright point':'Geef een lichtpuntje') }}"><span class="newspaper-like-inner"><span class="newspaper-heart{{ $isLiked ? ' is-lit' : '' }}{{ session('article_heart_status') === 'given' ? ' lightpoint-burst' : '' }}" aria-hidden="true"></span><span>{{ $isLiked?($en?'Bright point given':'Lichtpuntje gegeven'):($en?'Give a bright point':'Geef een lichtpuntje') }}</span><span class="newspaper-number">{{ number_format((int)$seoArticle->likes_count,0,$en?'.':',',$en?',':'.') }}</span></span></button></form>
@include('shared.heart-names',['kind'=>'artikel','id'=>$seoArticle->id,'count'=>(int)$seoArticle->likes_count])
</div><span class="newspaper-views"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg><span data-read-count aria-live="polite"><span class="newspaper-number">{{ number_format((int)$seoArticle->views_count,0,$en?'.':',',$en?',':'.') }}</span><span>{{ $en?'reads':'keer gelezen' }}</span></span></span>
</div><button type="button" class="share-story newspaper-share-toggle" data-share="{{ $seoArticle->id }}" aria-controls="shareOptions" aria-expanded="false">{{ $en?'Share this bright spot':'Deel dit lichtpuntje' }}</button></div>
<footer class="newspaper-credits"><div class="article-source">
@if($own)<span>{{ $en?'From our community':'Van onze community' }}</span><strong>{{ $seoArticle->source_name }}</strong>
@elseif(\App\Support\StorySeo::safeUrl($seoArticle->source_url))<a href="{{ $seoArticle->source_url }}" target="_blank" rel="noopener noreferrer">{{ $seoArticle->source_name }} ↗</a>
@else<strong>{{ $seoArticle->source_name }}</strong>
@endif
@if($seoArticle->published_at)<span aria-hidden="true">·</span><time datetime="{{ $seoArticle->published_at->toIso8601String() }}">{{ $seoArticle->published_at->format('d-m-Y') }}</time>@endif
@if($seoArticle->content_updated_at)<span>{{ $en?'Updated':'Bijgewerkt' }} <time datetime="{{ $seoArticle->content_updated_at->toIso8601String() }}">{{ $seoArticle->content_updated_at->format('d-m-Y') }}</time></span>@endif
</div>
@include('shared.source-attribution',['attribution'=>$seoArticle->source_attribution,'locale'=>$locale])
@if($hasPhoto && !($seoArticle->photo['generated']??false) && ($seoArticle->photo['creator']??false))
<p class="photo-credit">{{ $en?'Photo:':'Foto:' }} {{ $seoArticle->photo['creator'] }}
@if(\App\Support\StorySeo::safeUrl($seoArticle->photo['source_url']??null)) · <a href="{{ $seoArticle->photo['source_url'] }}" rel="noopener noreferrer" target="_blank">{{ $seoArticle->photo['source_name']??($en?'Original photo':'Originele foto') }}</a>@endif
@if(\App\Support\StorySeo::safeUrl($seoArticle->photo['license_url']??null)) · <a href="{{ $seoArticle->photo['license_url'] }}" rel="noopener noreferrer" target="_blank">{{ $seoArticle->photo['license']??'Licentie' }}</a>@endif
{{ $seoArticle->photo['attribution']??$seoArticle->photo['credit']??'' }}</p>
@endif
</footer>
</article>
@include('article.initial-comments')

@if(isset($relatedArticles)&&$relatedArticles->isNotEmpty())
<aside class="newspaper-related"><h3>{{ $en?'More bright spots to discover':'Meer lichtpuntjes om te ontdekken' }}</h3><div class="newspaper-related-grid">@foreach($relatedArticles as $related)<a class="newspaper-related-card" href="{{ \App\Support\StorySeo::path($related,$locale) }}" data-related-story="{{ $related->id }}">@if(\App\Support\StorySeo::safeUrl($related->photo['url']??null))<img src="{{ $related->photo['url'] }}" alt="" loading="lazy" width="100" height="82">@else<span class="related-paper-sun" aria-hidden="true">☀</span>@endif<span><strong>{{ $related->{$locale}['title'] }}</strong><span>{{ $en?'Read this bright spot →':'Lees dit lichtpuntje →' }}</span></span></a>@endforeach</div></aside>
@endif

</div>
