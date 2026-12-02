@if(\App\Support\SiteMailPreferences::showPrompt(auth()->user(),$mailKind))
@php($mailEn=app()->getLocale()==='en')
<form class="site-mail-prompt" method="post" action="/profiel/mail/uitnodiging/{{ $mailKind }}?lang={{ app()->getLocale() }}" @if(!empty($ajaxMailPrompt)) data-site-mail-prompt="{{ $mailKind }}" @endif>
    @csrf
    <div>
        <strong>{{ $mailKind==='daily' ? ($mailEn?'Three more bright spots tomorrow?':'Morgen weer drie lichtpuntjes?') : ($mailEn?'Want an email when someone replies?':'Wil je een mailtje als iemand reageert?') }}</strong>
        @if($mailKind==='daily')
        <p>{{ $mailEn?'Get the daily pick, most-read and most-loved articles in your inbox.':'Ontvang elke dag het lichtpuntje van de dag, het meest gelezen en het meest geliefde artikel.' }}</p>
        @endif
    </div>
    <div class="site-mail-prompt-actions">
        <button name="choice" value="subscribe">{{ $mailKind==='daily' ? ($mailEn?'Send me the daily email':'Stuur mij de dagelijkse mail') : ($mailEn?'Turn on reply emails':'Zet reactiemails aan') }}</button>
        <button name="choice" value="dismiss">{{ $mailEn?'No thanks':'Nee, bedankt' }}</button>
    </div>
    @if(!empty($ajaxMailPrompt))<span role="alert" hidden>{{ $mailEn?'Could not save your choice. Try again.':'Je keuze kon niet worden opgeslagen. Probeer het opnieuw.' }}</span>@endif
</form>
@endif
