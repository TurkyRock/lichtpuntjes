@php
$en=app()->getLocale()==='en';
$current=$progress['current'];
$next=$progress['next'];
@endphp
@push('page-styles')<link rel="stylesheet" href="/css/badge-path.css?v={{ filemtime(public_path('css/badge-path.css')) }}"><script src="/js/badge-path.js?v={{ filemtime(public_path('js/badge-path.js')) }}" defer></script>@endpush
<section class="badge-path" aria-label="{{ $en?'Your badge collection':'Jouw badgeverzameling' }}">
<div class="badge-path-summary">
<div class="badge-path-total"><strong>{{ $progress['points'] }}</strong><span>{{ $en?'bright points':'lichtpunten' }}</span></div>
<div class="badge-path-count"><strong>{{ $progress['earned_count'] }} <span>{{ $en?'of':'van' }}</span> {{ $progress['total_badges'] }}</strong><span>{{ $en?'badges earned':'badges behaald' }}</span></div>
<div class="badge-path-current">@include('shared.paper-badge',['badge'=>$current])<div><span>{{ $en?'Your current badge':'Jouw huidige badge' }}</span><strong>{{ $current['name'] }}</strong></div></div>
@if($next)<div class="badge-path-next">@include('shared.paper-badge',['badge'=>$next])<div><span>{{ $en?'Next badge':'Volgende badge' }}</span><strong>{{ $next['name'] }}</strong><span>{{ $en?'Another ':'Nog ' }}<b>{{ $next['points']-$progress['points'] }}</b> {{ $en?'bright points':'lichtpunten' }}</span></div></div>@else<div class="badge-path-next"><strong>{{ $en?'Every badge earned!':'Alle badges behaald!' }}</strong><span>{{ $en?'Keep sharing a little light.':'Blijf een beetje licht doorgeven.' }}</span></div>@endif
<progress value="{{ $progress['progress'] }}" max="100" aria-label="{{ $en?'Progress towards your next badge':'Voortgang naar je volgende badge' }}">{{ $progress['progress'] }}%</progress>
</div>
<div class="badge-earn-invites" aria-label="{{ $en?'Share a moment or write a story':'Deel een momentje of schrijf een verhaal' }}">
<article class="badge-earn-invite badge-earn-invite-moment">
<span class="badge-earn-invite-label">{{ $en?'A little moment':'Een klein moment' }}</span>
<h2>{{ $en?'What made your day a little brighter?':'Wat maakte jouw dag lichter?' }}</h2>
<a href="/mijn-momentjes?lang={{ $en?'en':'nl' }}#new-moment">{{ $en?'Share a moment':'Deel een momentje' }} <span aria-hidden="true">→</span></a>
</article>
<button type="button" class="badge-earn-invite badge-earn-invite-help" data-badge-guide-open aria-haspopup="dialog" aria-controls="badgeGuide">{{ $en?'How do I earn bright points?':'Hoe verdien ik lichtpuntjes?' }}</button>
<article class="badge-earn-invite badge-earn-invite-story">
<span class="badge-earn-invite-label">{{ $en?'Your own story':'Een eigen verhaal' }}</span>
<h2>{{ $en?'What good initiative deserves more attention?':'Welk mooi initiatief verdient aandacht?' }}</h2>
<a href="/lichtpuntje/schrijven?lang={{ $en?'en':'nl' }}">{{ $en?'Write a story':'Schrijf een verhaal' }} <span aria-hidden="true">→</span></a>
</article>
</div>
<dialog id="badgeGuide" class="badge-guide-dialog" data-badge-guide aria-labelledby="badgePointsTitle">
<form method="dialog"><button class="quiet">{{ $en?'Close':'Sluiten' }}</button></form>
@include('community.points-explained')
</dialog>
<ol class="badge-path-grid">
@foreach($progress['stages'] as $stage)
@php
$earned=$stage['points']<=$progress['points'];
$isCurrent=$stage['id']===$current['id'];
$isNext=$next&&$stage['id']===$next['id'];
@endphp
<li id="badge-step-{{ $stage['id'] }}" class="badge-path-step {{ $earned?'is-earned':'is-locked' }} {{ $isCurrent?'is-current':'' }} {{ $isNext?'is-next':'' }}" data-badge-id="{{ $stage['id'] }}" data-badge-points="{{ $stage['points'] }}" data-badge-name="{{ $stage['name'] }}" @if($isCurrent)aria-current="step"@endif>
<span class="badge-path-number" aria-hidden="true">{{ str_pad((string)$loop->iteration,2,'0',STR_PAD_LEFT) }}</span>
<div class="badge-path-disc">@include('shared.paper-badge',['badge'=>$stage])</div>
<h2>{{ $stage['name'] }}</h2><p>{{ $stage['points'] }} {{ $en?'bright points':'lichtpunten' }}</p>
<span class="badge-path-state">{{ $isCurrent?($en?'You are here':'Hier sta je'):($isNext?($en?'Next badge':'Volgende badge'):($earned?($en?'Unlocked':'Vrijgespeeld'):($en?'Still locked':'Nog op slot'))) }}</span>
<details class="badge-path-description"><summary>{{ $en?'About this badge':'Over deze badge' }}</summary><p>{{ $stage['description'] }}</p></details>
</li>
@endforeach
</ol>
</section>
