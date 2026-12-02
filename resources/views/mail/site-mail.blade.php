<!doctype html>
<html lang="{{ $language }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $heading }}</title></head>
<body style="margin:0;padding:24px 12px;background:#f4f2e7;color:#213e34;font:16px/1.6 system-ui,sans-serif">
<main style="max-width:560px;margin:auto;padding:24px;background:#fffdf5;border-radius:12px">
    <p style="color:#385447;font-weight:bold">☀ Jouw Lichtpuntjes</p>
    <h1 style="font:700 29px/1.2 Georgia,serif">{{ $heading }}</h1>
    <p style="white-space:pre-line">{{ $intro }}</p>
    @foreach($items as $item)
    <p style="padding:12px 0;border-top:1px solid #dfe5d6">
        <strong>{{ $item['label'] }}</strong><br>
        <a href="{{ $item['url'] }}" style="color:#20564a">{{ $item['title'] }}</a>
    </p>
    @endforeach
    <p>{{ $language==='en'?'See you soon,':'Tot snel,' }}<br>Jouw Lichtpuntjes</p>
    <p style="border-top:1px solid #dfe5d6;padding-top:12px;font-size:14px">
        <a href="{{ $preferencesUrl }}" style="color:#20564a">{{ $language==='en'?'Manage email preferences':'Mailvoorkeuren aanpassen' }}</a><br>
        <a href="{{ $unsubscribeUrl }}" style="color:#20564a">{{ $language==='en'?'Unsubscribe from this email type':'Afmelden voor dit type mail' }}</a>
    </p>
</main>
</body>
</html>
