@extends('community.layout')
@section('title','Nieuws beoordelen | Jouw Lichtpuntjes')
@section('content')
<section class="panel">
    <h1>Nieuws beoordelen</h1>
    <p>Herbekijk artikelen die AI heeft afgewezen of waarvoor AI te weinig informatie vond. Je oordeel en toelichting helpen bij volgende beoordelingen in dezelfde categorie.</p>
    <form method="get" action="/beheer/nieuwsbeoordeling">
        <label>Periode <select name="period"><option value="day" @selected($period==='day')>Afgelopen 24 uur</option><option value="all" @selected($period==='all')>Alle datums</option></select></label>
        <label>Categorie <select name="category"><option value="">Alle categorieën</option>@foreach(\App\Services\NewsCategoryBalance::CATEGORIES as $name)<option value="{{ $name }}" @selected($category===$name)>{{ \App\Support\StorySeo::CATEGORIES[$name][0] }}</option>@endforeach</select></label>
        <label>Oordeel <select name="reviewed"><option value="0" @selected(!$reviewed)>Nog te beoordelen</option><option value="1" @selected($reviewed)>Beoordeeld</option></select></label>
        <button type="submit">Toon artikelen</button>
    </form>
    <p class="small">{{ $articles->total() }} artikelen</p>
    @forelse($articles as $article)
        <article class="panel">
            <h2>#{{ $article->id }} {{ $article->source_title }}</h2>
            <p class="small">{{ \App\Support\StorySeo::CATEGORIES[$article->category][0] ?? $article->category }} · {{ $article->source_name }}</p>
            @if($article->reason || ($article->editorial_review['reason'] ?? false))
                <p><strong>Reden van AI</strong><br>{{ $article->editorial_review['reason'] ?? $article->reason }}</p>
            @endif
            <details><summary>Lees de brontekst</summary><p>{{ $article->source_description }}</p>
                @if(in_array(parse_url($article->source_url ?? '',PHP_URL_SCHEME),['http','https'],true))<a href="{{ $article->source_url }}" target="_blank" rel="noopener noreferrer">Open de oorspronkelijke bron ↗</a>@endif
            </details>
            @if($reviewed)
                <p><strong>{{ $article->editorial_review['decision']==='suitable'?'Geschikt':'Ongeschikt' }}</strong><br>{{ $article->editorial_review['note'] }}</p>
                <p class="small">{{ \App\Http\Controllers\ArticleAdminController::STATUSES[$article->status] ?? $article->status }}</p>
            @else
                <form method="post" action="/beheer/nieuwsbeoordeling/{{ $article->id }}">
                    @csrf
                    <label>Waarom past dit wel of niet bij Lichtpuntjes?
                        <textarea name="note" maxlength="500" rows="2" required></textarea>
                    </label>
                    <button name="decision" value="suitable">Geschikt · opnieuw controleren</button>
                    <button name="decision" value="rejected" class="quiet">Ongeschikt</button>
                </form>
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
