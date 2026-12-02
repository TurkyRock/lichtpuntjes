<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>{{ app()->getLocale()==='en'?'Unsubscribe':'Afmelden' }} · Jouw Lichtpuntjes</title></head>
<body>
<main>
<h1>{{ app()->getLocale()==='en'?'Unsubscribe from this email type':'Afmelden voor dit type mail' }}</h1>
<p>{{ \App\Support\SiteMailPreferences::OPTIONS[$kind][app()->getLocale()==='en'?1:0] }}</p>
@if($done)
<p role="status">{{ app()->getLocale()==='en'?'You are unsubscribed from this email type.':'Je bent afgemeld voor dit type mail.' }}</p>
@else
<form method="post" action="{{ request()->fullUrl() }}">@csrf<button type="submit">{{ app()->getLocale()==='en'?'Unsubscribe':'Afmelden' }}</button></form>
@endif
</main>
</body>
</html>
