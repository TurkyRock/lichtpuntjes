@php($mailEn=app()->getLocale()==='en')
<fieldset>
<legend>{{ $mailEn?'Email from Jouw Lichtpuntjes (optional)':'Mail van Jouw Lichtpuntjes (vrijwillig)' }}</legend>
<input type="hidden" name="site_mail_form" value="1">
@foreach(\App\Support\SiteMailPreferences::OPTIONS as $kind=>$label)
<label class="registration-consent"><input type="checkbox" name="site_mail[{{ $kind }}]" value="1" @checked(old('site_mail_form') ? old('site_mail.'.$kind) : isset($member?->site_mail_preferences[$kind]))> <span>{{ $label[$mailEn?1:0] }}</span></label>
@endforeach
<p class="small">{{ $mailEn?'Change your choices in your account or unsubscribe from any email.':'Pas je keuzes aan in je account of meld je af via elke mail.' }}</p>
</fieldset>
