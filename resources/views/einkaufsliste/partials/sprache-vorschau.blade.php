{{--
    Vorschau für "Mehrere auf einmal": was aus dem gesprochenen oder
    diktierten Satz verstanden wurde, je Artikel eine Zeile.

    Dasselbe Markup für beide Wege: Das Skript holt es per fetch und setzt
    es in die Seite ein, ohne JavaScript steht es auf einer eigenen Seite
    (einkaufsliste/mehrere). Die Stile kommen aus partials/spracheingabe.

    Erwartet: $zeilen (siehe SpokenListController::zeilen), $satz, $ziel.
--}}
<form method="POST" action="{{ route('einkaufsliste.eintraege.mehrere') }}" class="sv" data-sprache-vorschau-formular>
    @csrf
    <input type="hidden" name="ziel" value="{{ $ziel }}">

    <p class="sv-verstanden">
        Verstanden: „{{ \Illuminate\Support\Str::limit($satz, 300) }}“
    </p>

    @if (count($zeilen) === 0)
        <p class="sv-leer">Darin war kein Artikel zu erkennen. Noch einmal versuchen?</p>
    @else
        <ul class="sv-zeilen">
            @foreach ($zeilen as $i => $zeile)
                {{-- Menge und Name bleiben editierbar: "Meer" statt "Mehl"
                     ist mit zwei Tastendrücken repariert. --}}
                <li class="sv-zeile">
                    <input type="checkbox" name="zeilen[{{ $i }}][an]" value="1" checked
                           id="sv-an-{{ $i }}" aria-label="{{ $zeile['text'] }} eintragen">
                    <input type="text" name="zeilen[{{ $i }}][menge]" value="{{ $zeile['menge'] }}"
                           class="sv-menge" placeholder="Menge" maxlength="40" autocomplete="off"
                           aria-label="Menge">
                    <input type="text" name="zeilen[{{ $i }}][text]" value="{{ $zeile['text'] }}"
                           class="sv-text" maxlength="200" autocomplete="off" aria-label="Artikel">
                    <span class="sv-info">
                        @if ($zeile['katalog'])
                            {{ $zeile['gruppe'] ?? 'aus dem Katalog' }}
                        @else
                            {{ $zeile['gruppe'] ? 'neu · '.$zeile['gruppe'] : 'neu' }}
                        @endif
                        @if ($zeile['vorhanden'] !== null)
                            · <span class="sv-drauf">steht drauf · {{ $zeile['vorhanden'] }}</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @endif

    <div class="sv-knoepfe">
        @if (count($zeilen) > 0)
            <button type="submit" class="sv-ok">
                {{ count($zeilen) === 1 ? 'Auf die Liste' : 'Alle '.count($zeilen).' auf die Liste' }}
            </button>
        @endif
        {{-- Ohne JavaScript ein Link zurück, mit JavaScript schließt das
             Skript die Vorschau an Ort und Stelle. --}}
        <a href="{{ route($ziel === 'einkaufen' ? 'einkaufsliste.einkaufen' : 'einkaufsliste.index') }}"
           class="sv-verwerfen" data-sprache-verwerfen>Verwerfen</a>
    </div>
</form>
