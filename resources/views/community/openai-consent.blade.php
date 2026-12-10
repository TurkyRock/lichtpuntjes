@php($provider = \App\Services\ContributionConsent::cloudProvider())
@if($provider)
<label class="small">
    <input type="checkbox" name="openai_consent" value="{{ \App\Services\ContributionConsent::cloudVersion() }}" required @checked(old('openai_consent') === \App\Services\ContributionConsent::cloudVersion())>
    <span>{{ str_replace('{provider}', $provider, $en ? 'I agree that Jouw Lichtpuntjes sends this contribution to the AI provider ({provider}) for review and translation. If I request an illustration, the provider may also help prepare or review it.' : 'Ik geef toestemming om deze bijdrage naar de AI-dienst ({provider}) te sturen voor controle en vertaling. Vraag ik een illustratie aan, dan mag die dienst ook helpen die voor te bereiden of te controleren.') }}</span>
</label>
<p class="small"><a href="/privacy?lang={{ $en?'en':'nl' }}">{{ $en?'Privacy and how to withdraw consent':'Privacy en toestemming intrekken' }}</a></p>
@endif
