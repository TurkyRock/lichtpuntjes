@extends('community.layout')
@section('content')
@php($locale=app()->getLocale()==='en'?'en':'nl')
<h1>{{ $locale==='en'?'Privacy at Jouw Lichtpuntjes':'Privacy bij Jouw Lichtpuntjes' }}</h1><p>{{ $locale==='en'?'Your stories deserve care, and so do your data.':'Je verhalen verdienen zorg, en je gegevens ook.' }}</p>
@php($provider = \App\Services\ContributionConsent::cloudProvider())
@foreach(config('privacy-content') as $section)
@if(\App\Services\ContributionConsent::cloudProvider() && $section['nl'][0]==='Lokale AI en afbeeldingen')
<section class="panel">
    <h2>{{ str_replace('{provider}', $provider, $locale==='en'?'{provider} and illustrations':'{provider} en illustraties') }}</h2>
    <p>{{ str_replace('{provider}', $provider, $locale==='en'?'If you agree when submitting a contribution, we send the text to {provider} for review and translation. For an illustration, {provider} may extract a general subject from your text or review the generated image. ComfyUI creates the images. Profile photo review stays separate.':'Als je bij het indienen toestemming geeft, sturen we de tekst naar {provider} voor controle en vertaling. Voor een illustratie kan {provider} een algemeen onderwerp uit je tekst halen of het gegenereerde beeld controleren. ComfyUI maakt de beelden. De controle van profielfoto’s staat hier los van.') }}</p>
    <p>{{ str_replace('{provider}', $provider, $locale==='en'?'We do not send your account email, password or payment details as separate fields. Anything you include in your text can be processed. Consent previously given for local AI does not apply to {provider}. To withdraw permission for future processing, permanently delete the contribution or submit a privacy request.':'We sturen je e-mailadres, wachtwoord en betaalgegevens niet als aparte velden mee. Wat je zelf in je tekst zet, kan wel worden verwerkt. Eerdere toestemming voor lokale AI geldt niet voor {provider}. Wil je dat we je bijdrage niet meer verwerken? Verwijder haar definitief of dien een privacyverzoek in.') }}</p>
    <p><a href="{{ $provider === 'Gemini' ? 'https://ai.google.dev/gemini-api/terms' : 'https://developers.openai.com/api/docs/guides/your-data' }}">{{ str_replace('{provider}', $provider, $locale==='en'?'How {provider} handles API data':'Hoe {provider} met API-gegevens omgaat') }}</a></p>
</section>
@else
<section class="panel"><h2>{{ $section[$locale][0] }}</h2>@foreach(explode("\n",$section[$locale][1]) as $paragraph)<p>{{ \App\Services\ContributionConsent::cloudProvider() ? str_replace(['lokale AI-controle','local AI review'], ['controle door '.$provider, $provider.' review'], $paragraph) : $paragraph }}</p>@endforeach</section>
@endif
@endforeach
<section class="panel">
<h2>{{ $locale==='en'?'Optional emails':'Vrijwillige e-mails' }}</h2>
<p>{{ $locale==='en'?'We use your verified email address to send only the types of optional email you choose. We record your choices and when you gave consent. Change your choices in your account or unsubscribe from a category through the link in each email. Account and security emails remain separate.':'We gebruiken je bevestigde e-mailadres voor de soorten vrijwillige mail die je kiest. We leggen je keuzes vast en wanneer je toestemming gaf. Je kunt je keuzes aanpassen in je account of je via een link in elke mail afmelden voor dat soort mail. Account- en beveiligingsmails staan hier los van.') }}</p>
</section>
<p><a href="mailto:{{ config('privacy.email') }}">{{ config('privacy.email') }}</a> · <a href="/privacy/verzoeken?lang={{ $locale }}">{{ $locale==='en'?'My details':'Mijn gegevens' }}</a> · <a href="/cookies?lang={{ $locale }}">Cookies</a> · <a href="/contact?lang={{ $locale }}">Contact</a></p>
<p><a href="https://www.autoriteitpersoonsgegevens.nl/themas/basis-avg/privacyrechten-avg" rel="noopener noreferrer" target="_blank">Autoriteit Persoonsgegevens</a> · <a href="https://policies.google.com/privacy" rel="noopener noreferrer" target="_blank">Google</a> · <a href="https://www.mollie.com/legal/privacy" rel="noopener noreferrer" target="_blank">Mollie</a></p>
@endsection
