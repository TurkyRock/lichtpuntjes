@if(\App\Support\SiteMailPreferences::showPrompt(auth()->user(),$mailKind))
@php($mailEn=app()->getLocale()==='en')
<form class="site-mail-prompt{{ $mailKind === 'daily' ? ' site-mail-prompt-daily' : '' }}" method="post" action="/profiel/mail/uitnodiging/{{ $mailKind }}?lang={{ app()->getLocale() }}" @if(!empty($ajaxMailPrompt)) data-site-mail-prompt="{{ $mailKind }}" @endif>
    @csrf
    @if($mailKind === 'daily')<span class="site-mail-prompt-bulb" aria-hidden="true"></span>@endif
    <div class="site-mail-prompt-copy">
        <strong>{{ $mailKind==='daily' ? ($mailEn?'Three more bright spots tomorrow?':'Morgen weer drie lichtpuntjes?') : ($mailEn?'Want an email when someone replies?':'Wil je een mailtje als iemand reageert?') }}</strong>
        @if($mailKind==='daily')
        <p>{{ $mailEn?'Three positive stories in your inbox every morning.':'Elke ochtend drie positieve verhalen in je inbox.' }}</p>
        @endif
    </div>
    <div class="site-mail-prompt-actions">
        <button name="choice" value="subscribe">{{ $mailKind==='daily' ? ($mailEn?'Get the daily email →':'Ontvang de dagelijkse mail →') : ($mailEn?'Turn on reply emails':'Zet reactiemails aan') }}</button>
        <button name="choice" value="dismiss">{{ $mailKind === 'daily' ? ($mailEn?'Maybe later':'Misschien later') : ($mailEn?'No thanks':'Nee, bedankt') }}</button>
    </div>
    @if(!empty($ajaxMailPrompt))<span role="alert" hidden>{{ $mailEn?'Could not save your choice. Try again.':'Je keuze kon niet worden opgeslagen. Probeer het opnieuw.' }}</span>@endif
</form>
@endif
