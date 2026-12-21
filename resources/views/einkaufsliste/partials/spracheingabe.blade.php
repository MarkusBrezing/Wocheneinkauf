{{--
    Spracheingabe: Mikrofonknopf und Vorschau für "Mehrere auf einmal".

    Eingebunden auf der Listenseite und in der Einkaufsansicht. Läuft in
    beiden Layouts, deshalb bringen die Vorschau-Elemente (.sv-…) ihre Stile
    selbst mit und verlassen sich nur auf die gemeinsamen Farbvariablen.

    Die Erkennung macht der Browser (Web Speech API), nicht der Server:
    Chrome schickt die Aufnahme dazu an Google, Edge an Microsoft, Safari an Apple.
    Die Anwendung bekommt nur den erkannten Text. Deshalb
      - startet nichts ohne Knopfdruck,
      - sagt ein einmaliger Hinweis vor dem ersten Gebrauch, wohin die
        Aufnahme geht (gemerkt im localStorage),
      - bleibt der Knopf verborgen, wo der Browser die Schnittstelle nicht
        hat (Firefox) oder die Seite nicht über HTTPS kommt.
    Das Feld "Mehrere auf einmal" und die Diktiertaste der Telefontastatur
    funktionieren unabhängig davon überall.

    Knöpfe tragen data-sprache-knopf und beschreiben per Attribut, wohin
    das Ergebnis geht:
      data-ziel     "liste" oder "einkaufen" -- wohin es nach dem Eintragen zurückgeht
      data-ausgabe  Element, das die Vorschau aufnimmt
      data-status   Element für "Ich höre zu …" und Fehlermeldungen
      data-feld     (optional) Textfeld, in das der erkannte Satz geschrieben wird
      data-oeffne   (optional) <details>, das vorher aufgeklappt wird
      data-blatt    (optional) Element, das beim Start eingeblendet wird
    Formulare mit data-sprache-formular schicken ihr Feld "satz" ebenfalls
    an die Vorschau, statt die Seite zu wechseln.
--}}
<style>
    [data-sprache-knopf][hidden] { display: none !important; }
    .sprache-knopf { display: inline-flex; align-items: center; justify-content: center; gap: 0.35rem; }
    .sprache-knopf svg { width: 1.2em; height: 1.2em; flex: none; }
    .sprache-knopf.hoert { background: var(--akzent) !important; border-color: var(--akzent) !important;
        color: #FDFBF7 !important; animation: sprache-puls 1.2s ease-in-out infinite; }
    @keyframes sprache-puls { 50% { box-shadow: 0 0 0 0.45rem color-mix(in srgb, var(--akzent) 25%, transparent); } }
    @media (prefers-reduced-motion: reduce) { .sprache-knopf.hoert { animation: none; } }
    .sprache-status { margin: 0.4rem 0 0; min-height: 1.35em; color: var(--gedaempft); font-size: 0.9rem; }

    .sv { margin: 0.6rem 0 0; }
    .sv-verstanden { margin: 0 0 0.5rem; color: var(--gedaempft); font-size: 0.9rem; }
    .sv-leer { margin: 0.4rem 0; }
    .sv-zeilen { list-style: none; margin: 0; padding: 0; }
    .sv-zeile { display: grid; grid-template-columns: auto 5.5rem 1fr; gap: 0.2rem 0.45rem;
        align-items: center; padding: 0.45rem 0; border-bottom: 1px solid var(--rand); }
    .sv-zeile input[type=checkbox] { width: 1.3rem; height: 1.3rem; margin: 0; accent-color: var(--primaer); }
    .sv input[type=text] { width: 100%; box-sizing: border-box; margin: 0; padding: 0.45rem 0.55rem;
        font: inherit; color: var(--text); background: var(--hintergrund);
        border: 1px solid var(--rand); border-radius: 6px; }
    .sv-zeile:has(input[type=checkbox]:not(:checked)) .sv-menge,
    .sv-zeile:has(input[type=checkbox]:not(:checked)) .sv-text { opacity: 0.45; text-decoration: line-through; }
    .sv-info { grid-column: 2 / 4; font-size: 0.8rem; color: var(--gedaempft); }
    .sv-drauf { color: var(--akzent); }
    .sv-knoepfe { display: flex; gap: 0.6rem; align-items: center; margin-top: 0.7rem; flex-wrap: wrap; }
    .sv-ok { margin: 0; min-height: 46px; padding: 0.5rem 1.1rem; border-radius: 8px; cursor: pointer;
        font: inherit; font-weight: 600; color: #FDFBF7;
        background: var(--primaer); border: 1px solid var(--primaer); }
    .sv-verwerfen { color: var(--gedaempft); }

    /* In der Einkaufsansicht: ein Blatt über der Fußleiste, damit die Liste
       dahinter stehen bleibt und man nach dem Eintragen dort weitermacht. */
    .sv-blatt { position: fixed; left: 0; right: 0; bottom: 0; z-index: 40;
        max-height: 80vh; overflow-y: auto;
        padding: 0.9rem 0.9rem calc(0.9rem + env(safe-area-inset-bottom));
        background: var(--hintergrund); border-top: 2px solid var(--primaer);
        box-shadow: 0 -6px 24px rgba(0, 0, 0, 0.22); }
    .sv-blatt .sprache-status { font-size: 1.05rem; color: var(--text); margin-right: 2.5rem; }
    .sv-blatt-zu { position: absolute; top: 0.5rem; right: 0.6rem; margin: 0; padding: 0.2rem 0.6rem;
        font-size: 1.4rem; line-height: 1; cursor: pointer; color: var(--gedaempft);
        background: transparent; border: none; }
</style>

<script>
(function () {
    var Erkennung = window.SpeechRecognition || window.webkitSpeechRecognition;
    var url = {{ Js::from(route('einkaufsliste.sprache.vorschau')) }};
    var tokenMeta = document.querySelector('meta[name="csrf-token"]');
    var HINWEIS = 'wocheneinkauf-spracheingabe-hinweis';
    var laeuft = null;

    function el(sel) { return sel ? document.querySelector(sel) : null; }

    function melde(status, text) {
        if (status) { status.textContent = text; }
    }

    function verwerfenBinden(ausgabe, blatt) {
        var link = ausgabe.querySelector('[data-sprache-verwerfen]');
        if (!link) { return; }
        link.addEventListener('click', function (e) {
            e.preventDefault();
            ausgabe.innerHTML = '';
            if (blatt) { blatt.hidden = true; }
        });
    }

    /*
     * Den Satz zur Vorschau schicken. Der Server antwortet mit fertigem
     * HTML -- dasselbe, das ohne JavaScript als eigene Seite käme.
     */
    function vorschau(satz, ziel, ausgabe, status, blatt) {
        if (!ausgabe || !tokenMeta) { return false; }
        melde(status, 'Ich sehe nach …');

        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': tokenMeta.content,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ satz: satz, ziel: ziel })
        }).then(function (antwort) {
            // 419: Die Sitzung ist abgelaufen -- neu laden holt ein frisches Token.
            // Umgeleitet heißt hier: abgemeldet (zur Anmeldung) oder ein
            // Fehler in der Eingabe (zurück auf die Seite). Neu laden zeigt beides.
            if (antwort.status === 419 || antwort.redirected) { location.reload(); throw new Error('neu laden'); }
            if (!antwort.ok) { throw new Error(String(antwort.status)); }
            return antwort.json();
        }).then(function (daten) {
            melde(status, '');
            if (blatt) { blatt.hidden = false; }
            ausgabe.innerHTML = daten.html;
            ausgabe.hidden = false;
            verwerfenBinden(ausgabe, blatt);
            var erstes = ausgabe.querySelector('.sv-ok') || ausgabe.querySelector('[data-sprache-verwerfen]');
            if (erstes) { erstes.focus(); }
        }).catch(function () {
            melde(status, 'Die Vorschau ließ sich nicht laden. Besteht eine Verbindung?');
        });

        return true;
    }

    // Das Feld "Mehrere auf einmal": Vorschau an Ort und Stelle.
    document.querySelectorAll('[data-sprache-formular]').forEach(function (formular) {
        formular.addEventListener('submit', function (e) {
            var feld = formular.querySelector('[name="satz"]');
            if (!feld || feld.value.trim() === '') { return; }
            var ok = vorschau(feld.value, formular.dataset.ziel || 'liste',
                el(formular.dataset.ausgabe), el(formular.dataset.status), null);
            if (ok) { e.preventDefault(); }
        });
    });

    // Das Blatt der Einkaufsansicht schließen -- auch mitten im Zuhören.
    document.querySelectorAll('[data-blatt-zu]').forEach(function (zu) {
        zu.addEventListener('click', function () {
            if (laeuft) { laeuft.abort(); }
            var blatt = zu.closest('.sv-blatt');
            if (blatt) { blatt.hidden = true; }
        });
    });

    // Ohne Schnittstelle oder ohne HTTPS bleibt der Knopf verborgen.
    if (!Erkennung || !window.isSecureContext) { return; }

    var FEHLER = {
        'not-allowed': 'Kein Zugriff auf das Mikrofon. Bitte in den Einstellungen des Browsers erlauben.',
        'service-not-allowed': 'Kein Zugriff auf das Mikrofon. Bitte in den Einstellungen des Browsers erlauben.',
        'audio-capture': 'Kein Mikrofon gefunden.',
        'no-speech': 'Nichts gehört. Noch einmal?',
        'network': 'Die Spracherkennung braucht eine Internetverbindung.',
        'language-not-supported': 'Der Browser erkennt kein Deutsch.'
    };

    function hinweisBestaetigt() {
        try {
            if (localStorage.getItem(HINWEIS)) { return true; }
        } catch (e) { /* privater Modus: dann eben jedes Mal fragen */ }

        var ok = window.confirm(
            'Die Spracherkennung übernimmt Ihr Browser: Chrome schickt die Aufnahme dazu an Google, Edge an Microsoft, '
            + 'Safari an Apple. Diese Anwendung erhält nur den erkannten Text.\n\n'
            + 'Das Mikrofon hört nur zu, solange der Knopf rot leuchtet. Jetzt sprechen?'
        );

        if (ok) {
            try { localStorage.setItem(HINWEIS, '1'); } catch (e) { /* s. o. */ }
        }

        return ok;
    }

    function starte(knopf) {
        // Ein zweiter Druck beendet das Zuhören -- und wertet aus, was da ist.
        if (laeuft) { laeuft.stop(); return; }
        if (!hinweisBestaetigt()) { return; }

        var feld = el(knopf.dataset.feld);
        var status = el(knopf.dataset.status);
        var ausgabe = el(knopf.dataset.ausgabe);
        var blatt = el(knopf.dataset.blatt);
        var details = el(knopf.dataset.oeffne);
        var ziel = knopf.dataset.ziel || 'liste';
        var text = '';
        var fehler = false;

        if (details) { details.open = true; }
        if (blatt) { blatt.hidden = false; }
        if (ausgabe) { ausgabe.innerHTML = ''; }

        var r = new Erkennung();
        r.lang = 'de-DE';
        r.interimResults = true;
        r.continuous = false;
        r.maxAlternatives = 1;

        r.onstart = function () {
            knopf.classList.add('hoert');
            knopf.setAttribute('aria-pressed', 'true');
            melde(status, 'Ich höre zu … zum Beispiel „2 Liter Milch, Zwiebeln und Butter“.');
        };

        r.onresult = function (e) {
            text = '';
            for (var i = 0; i < e.results.length; i++) {
                text += e.results[i][0].transcript;
            }
            if (feld) { feld.value = text; }
            melde(status, '„' + text + '“');
        };

        r.onerror = function (e) {
            if (e.error === 'aborted') { return; }
            fehler = true;
            melde(status, FEHLER[e.error] || ('Die Spracherkennung ist fehlgeschlagen (' + e.error + ').'));
        };

        r.onend = function () {
            laeuft = null;
            knopf.classList.remove('hoert');
            knopf.setAttribute('aria-pressed', 'false');

            if (text.trim() !== '') {
                vorschau(text, ziel, ausgabe, status, blatt);
            } else if (!fehler) {
                melde(status, 'Nichts gehört. Noch einmal?');
            }
        };

        laeuft = r;

        try {
            r.start();
        } catch (e) {
            laeuft = null;
            melde(status, 'Die Spracherkennung ließ sich nicht starten.');
        }
    }

    document.querySelectorAll('[data-sprache-knopf]').forEach(function (knopf) {
        knopf.hidden = false;
        knopf.addEventListener('click', function (e) {
            e.preventDefault();
            starte(knopf);
        });
    });
})();
</script>
