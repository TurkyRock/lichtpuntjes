@extends('community.layout')
@section('content')
<section class="panel">
<h1>{{ app()->getLocale()==='en'?'Email preferences':'Mailvoorkeuren' }}</h1>
<form method="post" action="/profiel/mail?lang={{ app()->getLocale() }}">
@csrf
@include('community.site-mail-fields')
<button type="submit">{{ app()->getLocale()==='en'?'Save preferences':'Voorkeuren opslaan' }}</button>
</form>
<p><a href="/profiel?lang={{ app()->getLocale() }}">{{ app()->getLocale()==='en'?'Back to my account':'Terug naar mijn account' }}</a></p>
</section>
@endsection
