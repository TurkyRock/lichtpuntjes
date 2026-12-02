@extends('community.layout')
@section('content')
@php($en=app()->getLocale()==='en')
<h1>{{ $en?'Moment replies':'Momentreacties' }}</h1>
@forelse($replies as $reply)
<article class="panel">
    <p><strong>{{ $reply->user->name }}</strong> · {{ $reply->status==='approved'?($en?'Approved':'Goedgekeurd'):($en?'Awaiting review':'Wacht op controle') }}</p>
    <p>{{ $reply->body }}</p>
    <a href="/momentjes/{{ $reply->moment_id }}/reacties?lang={{ app()->getLocale() }}">{{ $en?'Open the moment':'Open het momentje' }}</a>
    <form method="post" action="/beheer/momentreacties/{{ $reply->id }}?lang={{ app()->getLocale() }}">
        @csrf
        @if($reply->status==='pending')<button name="decision" value="approved">{{ $en?'Approve':'Goedkeuren' }}</button>@endif
        <button name="decision" value="rejected">{{ $reply->status==='approved'?($en?'Withdraw':'Intrekken'):($en?'Reject':'Afwijzen') }}</button>
    </form>
</article>
@empty
<p>{{ $en?'No moment replies to review.':'Er staan geen momentreacties klaar voor controle.' }}</p>
@endforelse
{{ $replies->links() }}
@endsection
