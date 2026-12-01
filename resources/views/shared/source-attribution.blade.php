@if(!empty($attribution))
<p class="source-attribution small">@if(!empty($attribution['author'])){{ $locale==='en'?'Original author: ':'Oorspronkelijke auteur: ' }}{{ $attribution['author'] }}. @endif
@if(\App\Support\StorySeo::safeUrl($attribution['original_url']??'') && !empty($attribution['original_title']))
<a href="{{ $attribution['original_url'] }}" target="_blank" rel="noopener noreferrer">{{ $attribution['original_title'] }}</a> ·
@endif
{{ $attribution['credit']??'' }}
{{ $locale==='en'?'Summarised and translated by Jouw Lichtpuntjes.':'Samengevat en vertaald door Jouw Lichtpuntjes.' }}
@if(!empty($attribution['no_endorsement'])){{ $locale==='en'?'The original publisher does not necessarily endorse this adaptation.':'Deze bewerking valt onder de verantwoordelijkheid van Jouw Lichtpuntjes.' }}@endif
@if(\App\Support\StorySeo::safeUrl($attribution['license_url']??''))<a href="{{ $attribution['license_url'] }}" target="_blank" rel="noopener noreferrer">{{ $attribution['license'] }}</a>@endif</p>
@endif
