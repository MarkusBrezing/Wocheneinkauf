# Spracheingabe für die Einkaufsliste

Umgesetzt am 21.12.2026, Version 1.3.0.

## Ziel

Artikel per Sprache auf die Liste setzen, am Telefon mit einer Hand, auch
mehrere auf einmal: „zwei Liter Milch, drei Zwiebeln und Butter“ ergibt drei
Einträge, mit Menge, Einheit und Warengruppe wie bei getippter Eingabe.

## Was entstanden ist

| Teil | Datei |
|---|---|
| Satz in Zeilen zerlegen | `app/Modules/ShoppingList/Services/SpokenListSplitter.php` |
| Vorschau und Mehrfach-Eintrag | `app/Http/Controllers/SpokenListController.php`, Routen `einkaufsliste.sprache.vorschau` und `einkaufsliste.eintraege.mehrere` |
| Vorschau-Markup (für Skript und ohne Skript) | `resources/views/einkaufsliste/partials/sprache-vorschau.blade.php`, `einkaufsliste/mehrere.blade.php` |
| Mikrofonknopf, Skript, Stile | `resources/views/einkaufsliste/partials/spracheingabe.blade.php`, `components/mikrofon.blade.php` |
| Einbindung | Listenseite (Knopf und Feld *Mehrere auf einmal*), Einkaufsansicht (Knopf in der Fußleiste, Blatt von unten) |
| Kopfzeile | `Permissions-Policy` in `SicherheitsKopfzeilen` |
| Texte | Datenschutzerklärung Abschnitt 6, Handbuch Kapitel 2 und 3, CHANGELOG 1.3.0 |

## Designentscheidungen

**Die Erkennung macht der Browser, nicht der Server.** Auf dem STRATO-Webhosting
läuft keine eigene Spracherkennung, und ein bezahlter Cloud-Dienst mit
API-Schlüssel widerspräche dem Grundsatz „nichts von fremden Servern“. Die Web
Speech API gibt es in Chrome, Edge und Safari, in Firefox nicht. Dort bleibt
der Knopf verborgen, ebenso ohne HTTPS.

**Das Verstehen liegt auf dem Server.** Der Zerleger ist PHP, nicht
JavaScript: So ist er mit PHPUnit testbar, und das Tastaturdiktat (ins Feld
*Mehrere auf einmal*) geht denselben Weg wie der Mikrofonknopf.

**Der `ItemTextParser` bleibt unverändert.** Bei getippter Eingabe leitet ein
Komma eine Notiz ein („Brot, aufgebacken“). Die Spracherkennung setzt Kommas
aber zwischen Aufzählungsglieder. Deshalb zerlegt der neue Dienst den Satz
vorher in Zeilen und schickt jede einzeln durch den Parser.

**Im Zweifel nicht trennen.** Getrennt wird an Komma, „und“, „sowie“, Punkt.
Ohne Satzzeichen nur in zwei klaren Fällen: vor einer Zahl, wenn davor schon
ein Name steht und danach noch einer folgt („2 Liter Milch 3 Zwiebeln“), und
wenn *jedes* Wort ein Katalogartikel ist („Milch Eier Butter“). „Mehl Type
405“, „Milch 2 Liter“ und „Brot für 2 Tage“ bleiben ganz. Eine zu lange Zeile
sieht man in der Vorschau sofort; falsch zerschnittene sind lästiger.

**Immer erst die Vorschau.** Auch bei einem einzigen Artikel. Spracherkennung
irrt („Mehl“/„Meer“), und ein Fingertipp mehr ist billiger als ein falscher
Eintrag auf der Familienliste. Die Vorschau zeigt Katalogtreffer, Warengruppe
und „steht drauf“, Menge und Name sind dort noch editierbar.

**Ein Markup für beide Wege.** Die Vorschau-Route antwortet dem Skript mit
fertigem HTML statt mit Rohdaten; ohne JavaScript kommt dieselbe Vorschau als
eigene Seite. Das Eintragen ist in beiden Fällen ein gewöhnliches Formular.

**Alles oder nichts.** Der Mehrfach-Eintrag läuft in einer Transaktion, höchstens
30 Zeilen. Gleiche offene Artikel werden über `addOrMerge` zusammengeführt wie
bei der Einzeleingabe. `ziel` ist eine feste Auswahl (`liste`, `einkaufen`),
kein Rücksprung-URL: kein offener Umleiter.

**Einkaufsansicht: ein Knopf, kein Feld.** Die Einkaufsansicht hatte bewusst
kein Eingabefeld, weil die Tastatur die halbe Liste verdeckt. Ein Knopf
verdeckt nichts; die Vorschau schiebt sich als Blatt von unten herein und ist
mit × zu schließen.

**Das Pfund wird umgerechnet,** nicht als Einheit aufgenommen. Sonst stünden
„1 Pfund Hack“ und „500 g Hack“ nebeneinander, statt addiert zu werden.

**`Permissions-Policy: microphone=(self), camera=(), geolocation=()`.** Das
Mikrofon nur für die Anwendung selbst, die anderen Geräte für niemanden.

## Zur Prüfung gestellt

**Die Aufnahme geht an den Browserhersteller.** Chrome schickt sie an Google,
Edge an Microsoft, Safari an Apple, auch außerhalb der EU. Entschieden: Das
ist vertretbar, weil das Mikrofon nur auf Knopfdruck zuhört, ein einmaliger
Hinweis vor dem ersten Gebrauch sagt, wohin die Aufnahme geht (gemerkt im
`localStorage`), und die Datenschutzerklärung einen eigenen Abschnitt hat.
Rechtsgrundlage ist die Einwilligung durch den Knopfdruck. Wer das nicht will,
nutzt den Knopf nicht und schreibt ins Feld. Falls das anders gesehen wird: Der
Knopf lässt sich entfernen, ohne den Rest anzufassen (zwei `<button>` mit
`data-sprache-knopf`, Abschnitt 6 der Datenschutzerklärung).

## Bekannte Grenzen

- **Fehler bei der Vorschau kommen nicht als JSON.** Die Anwendung gibt JSON-Fehler
  nur unter `api/*` aus (`bootstrap/app.php`). Eine abgelaufene Anmeldung oder
  ein Validierungsfehler wird zur Umleitung. Das Skript lädt dann die Seite neu,
  statt eine Meldung zu zeigen.
- **Ohne Empfang keine Spracheingabe.** Die Erkennung braucht den Dienst des
  Browserherstellers, die Vorschau den Server.
- **„ein/eine“ zählt nur am Anfang** eines Gliedes als 1. „Brot für eine Woche“
  bleibt Text.

## Tests

- `tests/Unit/SpokenListSplitterTest.php`: 23 Beispielsätze (Trennung,
  Dezimalkomma, Füllwörter, Zahlwörter bis tausend, halbes Kilo, Pfund, Menge
  hinten, Typnummer, „und“ im Wort), Katalogtrennung, Obergrenze 30.
- `tests/Feature/Einkaufsliste/SpracheingabeTest.php`: Die Vorschau schreibt
  nichts, zeigt Katalog und „steht drauf“, kommt ohne JavaScript als Seite.
  Nur angehakte Zeilen werden eingetragen, gleiche addiert, mehr als 30
  abgewiesen. Rücksprung in die Einkaufsansicht, kein fremdes Ziel, kein
  fremder Katalog, nichts ohne Anmeldung, die Knöpfe stehen im Markup.
- `SicherheitTest`: die neue `Permissions-Policy`.

Die Spracherkennung selbst ist nicht automatisierbar. Im Browser geprüft
(lokal, mit vorgetäuschter `webkitSpeechRecognition`): Feld *Mehrere auf
einmal* → Vorschau → Abwählen → Eintragen; Einkaufsansicht → Knopf → Blatt →
Eintragen → zurück in der Einkaufsansicht. Noch offen und nur von Hand zu
prüfen: echte Erkennung auf Android/Chrome und iPhone/Safari, verweigertes
Mikrofon, installierte PWA.

## Abschluss-Check

- [x] Alle Tests grün
- [x] Vorschau und Eintragen im Browser durchgespielt, Liste und Einkaufsansicht
- [x] Datenschutzerklärung, Handbuch, CHANGELOG
- [ ] Echte Erkennung auf Android und iPhone (nach dem Hochladen)
- [ ] Version 1.3.0 taggen und veröffentlichen
