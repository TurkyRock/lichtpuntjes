@extends('community.layout')
@section('title','Nieuws beoordelen | Jouw Lichtpuntjes')
@section('content')
<section class="panel">
    <h1>Nieuws beoordelen</h1>
    <p>Hier staan de onbeoordeelde afkeuringen van vandaag. Geef aan of je het eens bent met de reden van de AI. Bij oneens gaat het artikel opnieuw door de controles. Een toelichting is optioneel.</p>
    @php($tips = app(\App\Services\NewsFeeds\LocalTips::class)->all())
    @if($tips)
        <details>
            <summary>Lokale nieuwstips van de afgelopen drie dagen ({{ count($tips) }})</summary>
            <p>Deze links zijn tips. Alleen een goedgekeurde bron kan leiden tot publicatie.</p>
            <ul>
                @foreach($tips as $tip)
                    <li>{{ date('d-m', $tip['timestamp']) }} · {{ $tip['outlet'] }} · <a href="{{ $tip['url'] }}" target="_blank" rel="noopener noreferrer">{{ $tip['title'] }}</a></li>
                @endforeach
            </ul>
        </details>
    @endif
    <form method="get" action="/beheer/nieuwsbeoordeling">
        <label>Categorie <select name="category"><option value="">Alle categorieën</option>@foreach(\App\Services\NewsCategoryBalance::CATEGORIES as $name)<option value="{{ $name }}" @selected($category===$name)>{{ \App\Support\StorySeo::CATEGORIES[$name][0] }}</option>@endforeach</select></label>
        <button type="submit">Toon artikelen</button>
    </form>
    <p class="small">{{ $articles->total() }} artikelen</p>
    @forelse($articles as $article)
        <article class="panel">
            @php($source = $sources[$article->id])
            <h2>#{{ $article->id }} {{ $source['title'] ?? 'Wacht op Nederlandse vertaling' }}</h2>
            <p class="small">{{ \App\Support\StorySeo::CATEGORIES[$article->category][0] ?? $article->category }} · {{ $article->source_name }}</p>
            @if(filled($source['reason'] ?? null))
                <p><strong>Reden van AI</strong><br>{{ $source['reason'] }}</p>
            @endif
            @if($source)
                <details><summary>Lees de bron in het Nederlands</summary>
                    <p>{{ $source['description'] }}</p>
                @if(in_array(parse_url($article->source_url ?? '',PHP_URL_SCHEME),['http','https'],true))<a href="{{ $article->source_url }}" target="_blank" rel="noopener noreferrer">Open de oorspronkelijke bron ↗</a>@endif
                </details>
                <form method="post" action="/beheer/nieuwsbeoordeling/{{ $article->id }}">
                    @csrf
                    <label>Toelichting (optioneel)
                        <textarea name="note" maxlength="500" rows="2"></textarea>
                    </label>
                    <button name="decision" value="agree" class="quiet">Eens</button>
                    <button name="decision" value="disagree">Oneens · opnieuw controleren</button>
                </form>
            @else
                <p>Ollama maakt de Nederlandse versie. Ververs de pagina om de vertaling op te halen.</p>
            @endif
        </article>
    @empty
        <p>Er zijn geen artikelen bij deze filters.</p>
    @endforelse
    <nav class="pagination" aria-label="Pagina’s met nieuwsbeoordelingen">
        @if($articles->previousPageUrl())<a href="{{ $articles->previousPageUrl() }}">← Vorige</a>@endif
        @if($articles->nextPageUrl())<a href="{{ $articles->nextPageUrl() }}">Volgende →</a>@endif
    </nav>
</section>
@endsection
