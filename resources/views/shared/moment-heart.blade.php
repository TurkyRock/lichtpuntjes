@php
$heartEn=app()->getLocale()==='en';
$separateHeartList=($showHeartNames??false) && auth()->user()?->is_admin && auth()->user()->hasVerifiedEmail();
$momentLit=in_array($moment->id,$likedMomentIds??[]) || ($moment->hearts_count??0)>0;
@endphp
@if($showHeartNames??false)<div class="heart-names-anchor">@endif
@auth
@if(auth()->id()!==$moment->user_id)
<form method="post" action="/momentjes/{{ $moment->id }}/hart" class="moment-heart" data-moment-heart data-moment-id="{{ $moment->id }}">@csrf<input type="hidden" name="liked" value="{{ in_array($moment->id,$likedMomentIds??[])?0:1 }}"><button type="submit" class="quiet moment-lightpoint" aria-pressed="{{ in_array($moment->id,$likedMomentIds??[])?'true':'false' }}" aria-label="{{ in_array($moment->id,$likedMomentIds??[])?($heartEn?'Take back bright point':'Lichtpuntje intrekken'):($heartEn?'Give a bright point':'Geef een lichtpuntje') }}"><span @class(['moment-lightpoint-bulb','is-lit'=>$momentLit]) aria-hidden="true"></span>@unless($separateHeartList)<span data-moment-lightpoint-count>{{ $moment->hearts_count??0 }}</span>@endunless</button><span class="moment-heart-status" role="status" aria-live="polite"></span></form>
@elseif(!$separateHeartList)<span class="small moment-lightpoint"><span @class(['moment-lightpoint-bulb','is-lit'=>$momentLit]) aria-hidden="true"></span>{{ $moment->hearts_count??0 }}</span>@endif
@else<a class="moment-heart-link moment-lightpoint" href="/inloggen?lang={{ $heartEn?'en':'nl' }}" aria-label="{{ $heartEn?'Sign in to give a bright point':'Log in om een lichtpuntje te geven' }}"><span @class(['moment-lightpoint-bulb','is-lit'=>$momentLit]) aria-hidden="true"></span>{{ $moment->hearts_count??0 }}</a>@endauth
@if($showHeartNames??false)@include('shared.heart-names',['kind'=>'moment','id'=>$moment->id,'count'=>$moment->hearts_count??0])</div>@endif
