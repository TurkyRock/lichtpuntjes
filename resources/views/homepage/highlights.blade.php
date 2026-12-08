@if(!empty($highlights))
<section class="daily-highlights" id="dailyHighlights" aria-label="{{ $locale==='en'?'Today’s bright spots':'Vandaag uitgelicht' }}">
@foreach($highlights as $highlight)
@php
    $story=$highlight['story'];
    $kind=$highlight['kind'];
    $labels=['daily'=>['Lichtpuntje van de dag','Bright spot of the day'],'featured'=>['Uitgelicht','Featured'],'reads'=>['Meest gelezen · 7 dagen','Most read · 7 days'],'likes'=>['Meeste lichtpuntjes · 7 dagen','Most bright points · 7 days'],'likes_total'=>['Meeste lichtpuntjes','Most bright points'],'discover'=>['Om te ontdekken','Discover a bright spot']];
@endphp
@if($loop->index===1)<div class="highlight-secondary">@endif
<article data-feature-card="{{ $story['id'] }}" class="highlight-card highlight-kind-{{ $kind }} {{ $loop->first?'highlight-main':'highlight-small' }}">
<span class="mobile-feature-badge">{{ $loop->first?($locale==='en'?'Bright spot of the day':'Lichtpuntje van de dag'):(in_array($kind,['likes','likes_total'])?($locale==='en'?'Most bright points':'Meeste lichtpuntjes'):($kind==='reads'?($locale==='en'?'Most read':'Meest gelezen'):($locale==='en'?'Discover':'Ontdek'))) }}</span>
<span class="highlight-sticker" aria-hidden="true">@if($loop->first)<img src="/images/site-paper-sun.svg" alt="" width="52" height="52">@elseif(in_array($kind,['likes','likes_total']))<span class="highlight-light-bulb-paper"><img src="/images/paper-light-bulb.svg" alt="" width="36" height="36"></span>@else<img src="/images/highlight-paper-star.svg" alt="" width="40" height="40">@endif</span><span class="highlight-leaves" aria-hidden="true"></span><div class="highlight-art"><a href="{{ $story['story_urls'][$locale] }}" data-feature-story="{{ $story['id'] }}" tabindex="-1" aria-hidden="true"><img data-article-photo src="{{ $story['photo']['url'] }}" alt="" width="1024" height="576" @if($loop->first)fetchpriority="high"@else loading="lazy"@endif></a>
</div>
<div class="highlight-copy">@if($loop->first)<span class="mobile-highlight-label">{{ $labels['daily'][$locale==='en'?1:0] }}</span>@else<span class="mobile-highlight-label" title="{{ $labels[$kind][$locale==='en'?1:0] }}">@if(in_array($kind,['likes','likes_total']))<img class="highlight-light-bulb" src="/images/paper-light-bulb.svg" alt="" width="16" height="16">@endif{{ in_array($kind,['likes','likes_total'])?($locale==='en'?'Most bright points':'Meeste lichtpuntjes'):($kind==='reads'?($locale==='en'?'Most read':'Meest gelezen'):($locale==='en'?'Discover':'Ontdek')) }}</span>@endif<div class="card-metadata"><p class="highlight-label">@if(in_array($kind,['likes','likes_total']))<img class="highlight-light-bulb" src="/images/paper-light-bulb.svg" alt="" width="16" height="16">@else<span aria-hidden="true">{{ in_array($kind,['daily','featured'])?'☀':($kind==='reads'?'▤':'✦') }}</span>@endif{{ $labels[$loop->first?'daily':$kind][$locale==='en'?1:0] }}</p>@include('shared.ai-image-label',['generated'=>$story['photo']['generated']??false])</div>
<h2><a href="{{ $story['story_urls'][$locale] }}" data-feature-story="{{ $story['id'] }}" aria-haspopup="dialog" aria-controls="reader">{{ $story[$locale]['title'] }}</a></h2>
<p class="highlight-teaser">{{ $story[$locale]['teaser']??'' }}</p>
<a class="highlight-read" href="{{ $story['story_urls'][$locale] }}" data-feature-story="{{ $story['id'] }}" aria-haspopup="dialog" aria-controls="reader">{{ $locale==='en'?'Read this bright spot →':'Lees dit lichtpuntje →' }}</a></div>
</article>
@if($loop->last && !$loop->first)</div>@endif
@endforeach
</section>
@endif
