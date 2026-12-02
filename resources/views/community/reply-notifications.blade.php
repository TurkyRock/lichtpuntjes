@extends('community.layout')
@section('title', app()->getLocale()==='en'?'Reply notifications':'Reactiemeldingen')
@section('content')
@php($notificationsEn=app()->getLocale()==='en')
<section class="panel reply-notifications">
    <h1>{{ $notificationsEn?'Reply notifications':'Reactiemeldingen' }}</h1>
    @if($notifications->contains(fn ($item) => $item['date']->toDateTimeString() > $seen))
    <form method="post" action="/profiel/reactiemeldingen/gelezen?lang={{ app()->getLocale() }}">
        @csrf
        <button type="submit">{{ $notificationsEn?'Mark all as read':'Markeer alles als gelezen' }}</button>
    </form>
    @endif
    @forelse($notifications as $notification)
    <article>
        <strong>{{ $notification['name'] }}</strong>
        <time datetime="{{ $notification['date']->toIso8601String() }}">{{ $notification['date']->copy()->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</time>
        @if($notification['date']->toDateTimeString() > $seen)<small>{{ $notificationsEn?'New':'Nieuw' }}</small>@endif
        <p>{{ $notification['body'] }}</p>
        <a href="{{ $notification['url'] }}">{{ $notification['context'] ?? ($notificationsEn?'View conversation':'Bekijk gesprek') }}</a>
    </article>
    @empty
    <p>{{ $notificationsEn?'You have no replies yet.':'Je hebt nog geen reacties ontvangen.' }}</p>
    @endforelse
    <p><a href="/profiel?lang={{ app()->getLocale() }}">{{ $notificationsEn?'Back to my account':'Terug naar mijn account' }}</a></p>
</section>
@endsection
