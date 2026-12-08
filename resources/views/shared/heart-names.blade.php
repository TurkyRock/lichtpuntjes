@if(auth()->user()?->is_admin && auth()->user()->hasVerifiedEmail())
<button type="button" class="heart-names-trigger" data-heart-names="/hartjes/{{ $kind }}/{{ $id }}" aria-haspopup="dialog" aria-label="{{ app()->getLocale()==='en'?'See who gave a bright point':'Bekijk wie een lichtpuntje gaf' }}">
    @if($kind==='artikel')<span class="article-lightpoint-count" aria-hidden="true"></span>@else<span aria-hidden="true">●</span>@endif <span data-heart-total>{{ $count }}</span>
</button>
@endif
