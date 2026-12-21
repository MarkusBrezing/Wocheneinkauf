@extends('layouts.app')
@section('title', 'Mehrere Artikel prüfen')

{{-- Die Vorschau ohne JavaScript. Mit Skript erscheint dieselbe Vorschau
     direkt auf der Listenseite bzw. in der Einkaufsansicht. --}}
@section('inhalt')
    <h1>Mehrere Artikel prüfen</h1>

    @include('einkaufsliste.partials.sprache-vorschau')

    @include('einkaufsliste.partials.spracheingabe')
@endsection
