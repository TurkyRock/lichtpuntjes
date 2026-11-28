@extends('community.layout')
@php($en = app()->getLocale() === 'en')
@section('content')
<h1>{{ $en ? 'Trash' : 'Prullenbak' }}</h1>
<p>{{ str_replace(':days', (string) config('retention.trash_days'), $en ? 'You can restore deleted moments for :days days before they are permanently removed. Restored moments are private.' : 'Je verwijderde momentjes kun je :days dagen terugzetten. Daarna verwijderen we ze definitief. Herstelde momentjes zijn eerst privé.') }}</p>
<p><a href="/mijn-momentjes?lang={{ app()->getLocale() }}">{{ $en ? 'Back to my moments' : 'Terug naar mijn momentjes' }}</a></p>
@forelse($moments as $moment)
<section class="panel">
    <p>{{ $moment->moment_date->format('d-m-Y') }}</p>
    <p>{{ $moment->body }}</p>
    <p>{{ $en ? 'Can be restored until' : 'Herstelbaar tot' }} {{ $moment->deleted_at->copy()->addDays(config('retention.trash_days'))->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</p>
    <div class="row">
        <form method="post" action="/mijn-momentjes/prullenbak/{{ $moment->id }}/herstellen">@csrf<button>{{ $en ? 'Restore as private' : 'Privé terugzetten' }}</button></form>
        <form method="post" action="/mijn-momentjes/prullenbak/{{ $moment->id }}">@csrf @method('DELETE')<button>{{ $en ? 'Delete permanently' : 'Definitief verwijderen' }}</button></form>
    </div>
</section>
@empty
<p>{{ $en ? 'Your trash is empty.' : 'Je prullenbak is leeg.' }}</p>
@endforelse
{{ $moments->links() }}
@endsection
