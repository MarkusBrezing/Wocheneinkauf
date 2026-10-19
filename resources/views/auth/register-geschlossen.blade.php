@extends('layouts.app')
@section('title', 'Konto anlegen')

@section('inhalt')
    <h1>Konto anlegen</h1>

    {{-- Die Registrierung ist geschlossen (REGISTRIERUNG_OFFEN=false). Der
         Weg über eine Einladung läuft nicht über diese Seite, sondern über
         den Link aus der Einladungsmail -- er bleibt offen. --}}
    <p class="hinweis">
        Neue Konten gibt es hier nur mit Einladung.
    </p>

    <p>
        Wer eingeladen wurde, öffnet den Link aus der Einladungsmail und legt sein
        Konto dort an. Wer schon zur Familie gehört, kann unter
        <em>Verwaltung › Familie</em> weitere Mitglieder einladen.
    </p>

    <p class="gedaempft"><a href="{{ route('login') }}">Ich habe schon ein Konto</a></p>
@endsection
