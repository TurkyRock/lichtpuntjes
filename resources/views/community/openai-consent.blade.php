@if(\App\Services\ContributionConsent::usesOpenAi())
<label class="small">
    <input type="checkbox" name="openai_consent" value="{{ \App\Services\ContributionConsent::OPENAI_VERSION }}" required @checked(old('openai_consent') === \App\Services\ContributionConsent::OPENAI_VERSION)>
    <span>{{ $en ? 'I agree that Jouw Lichtpuntjes sends this contribution to OpenAI for review and translation. If I request an illustration, OpenAI may also help prepare or review it.' : 'Ik geef toestemming om deze bijdrage naar OpenAI te sturen voor controle en vertaling. Vraag ik een illustratie aan, dan mag OpenAI ook helpen die voor te bereiden of te controleren.' }}</span>
</label>
<p class="small"><a href="/privacy?lang={{ $en?'en':'nl' }}">{{ $en?'Privacy and how to withdraw consent':'Privacy en toestemming intrekken' }}</a></p>
@endif
