@extends('community.layout')
@section('content')
@php($en=app()->getLocale()==='en')
<article class="panel">
    <a href="/momentjes?lang={{ app()->getLocale() }}">{{ $en?'Back to moments':'Terug naar de momentjes' }}</a>
    <h1>{{ $en?'A moment from':'Een momentje van' }} {{ $moment->user->name }}</h1>
    <p>{{ $moment->bodyFor() }}</p>
</article>
<section class="panel" id="reacties">
    <h2>{{ $en?'Replies':'Reacties' }}</h2>
    @forelse($replies as $reply)
        <article><strong>{{ $reply->user->name }}</strong><p>{{ $reply->body }}</p></article>
    @empty
        <p>{{ $en?'No replies yet.':'Er zijn nog geen reacties.' }}</p>
    @endforelse
    {{ $replies->links() }}
    @if(auth()->user()?->hasVerifiedEmail() && auth()->user()->community_accepted_at)
    <form method="post" action="/momentjes/{{ $moment->id }}/reacties?lang={{ app()->getLocale() }}">
        @csrf
        <label for="moment-reply">{{ $en?'Your reply':'Jouw reactie' }}</label>
        <textarea id="moment-reply" name="body" minlength="3" maxlength="500" required>{{ old('body') }}</textarea>
        <p class="small">{{ $en?'We review replies before publishing. Avoid private information.':'We controleren reacties vóór publicatie. Deel geen privégegevens.' }}</p>
        <button type="submit">{{ $en?'Send reply':'Reactie versturen' }}</button>
    </form>
    @elseif(auth()->guest())
    <a href="/inloggen?lang={{ app()->getLocale() }}">{{ $en?'Log in to reply':'Log in om te reageren' }}</a>
    @endif
</section>
@endsection
