@if(auth()->user()?->is_admin && auth()->user()->hasVerifiedEmail())
<button type="button" class="heart-names-trigger" data-heart-names="/hartjes/{{ $kind }}/{{ $id }}" aria-haspopup="dialog" aria-label="{{ app()->getLocale()==='en'?'See who gave a heart':'Bekijk wie een hartje gaf' }}">
    <span aria-hidden="true">♥</span> <span data-heart-total>{{ $count }}</span>
</button>
@endif
