# Einkaufsliste per Alexa („Zuruf“)

Umgesetzt am 21.12.2026, Version 1.4.0.

## Ziel

„Alexa, setze Milch und Eier auf die Einkaufsliste“ führt dazu, dass Milch und
Eier kurz darauf auf der Wocheneinkaufsliste stehen. Das geht ohne Handy und
ohne Vorschau, an jedem Echo im Haus.

## Ablauf

```
Echo ──► Amazon ──► Alexa Media Player ──► Home Assistant
                                           │  Automation: nur Sätze mit „liste“,
                                           │  nur das zuletzt angesprochene Gerät
                                           ▼
                               POST https://brezing.info/api/zuruf
                               Authorization: Bearer <Schlüssel>
                               { "text": "setze milch und eier auf die einkaufsliste",
                                 "kennung": "1797849387900", "geraet": "Schlafzimmer" }
                                           │
                                           ▼
           ListCommandMatcher → SpokenListSplitter → ItemTextParser → addOrMerge(source: voice)
```

## Was entstanden ist

| Teil | Datei |
|---|---|
| Zugangsschlüssel | Migration `2026_12_21_000100_create_family_access_keys_table`, `App\Core\Models\FamilyAccessKey`, `AccessKeyController`, Abschnitt *Alexa über Home Assistant* auf der Familienseite |
| Eingang | `ZurufController`, Route `POST /api/zuruf` (außerhalb der Sitzung, CSRF-Ausnahme in `bootstrap/app.php`) |
| Satzmuster | `App\Modules\ShoppingList\Services\ListCommandMatcher` |
| Kennzeichnung | `shopping_list_items.source` = `voice`, auf der Liste „· Alexa“ |
| Home Assistant | `/config/packages/wocheneinkauf.yaml` (REST-Befehl), Automation „Einkaufsliste an Wocheneinkauf“ |
| Texte | Datenschutzerklärung Abschnitt 6, Handbuch-Kapitel 2 und 10, CHANGELOG 1.4.0, Datenbankdoku |

## Designentscheidungen

**Alexas eigener Satz.** Mit „setze … auf die Einkaufsliste“ antwortet Alexa
sinnvoll. Mit einem erfundenen Satz („auf den Wocheneinkauf“) käme „Das weiß
ich leider nicht“, und eine Alexa-Routine kann keinen freien Text
weiterreichen. Die Artikel stehen dadurch auch auf Amazons Liste. Seit 2024
lässt Amazon Dritte nicht mehr an diese Liste, deshalb wird mitgelesen statt
abgeglichen.

**Home Assistant filtert grob, die App versteht.** Nur Sätze mit „liste“
verlassen das Haus. Ob ein Satz ein Auftrag ist, entscheidet der
`ListCommandMatcher` in PHP, weil er dort testbar ist. Fragen („was steht …“),
Vorlesen und Löschwünsche („lösche …“, „nimm … von der liste“) ergeben `null`.
Ebenso andere Listen: „to do liste“ passt nicht, weil vor „liste“ nur ein
Artikel stehen darf. Im Zweifel `null`: Ein verpasster Zuruf steht noch auf
Amazons Liste, ein falsch verstandener („vorlesen“) stünde als Artikel auf
unserer.

**Keine Vorschau, aber erkennbar.** Am Echo sieht niemand eine Vorschau.
Erkennungsfehler landen deshalb auf der Liste, mit dem Vermerk „· Alexa“. Das
ist besser als still verworfen.

**Schreibweise.** Alexa Media Player liefert klein und ohne Satzzeichen. Kennt
der Katalog den Artikel, gilt dessen Name („milch“ wird „Milch“), sonst wird
der erste Buchstabe groß geschrieben. Getrennt wird an „und“, an Zahlen und
über den Katalog („butter kaffee“ ergibt zwei Artikel, wenn beide im Katalog
stehen); das leistet der `SpokenListSplitter` aus 1.3.0 unverändert.

**Schlüssel statt Sitzung.** 48 zufällige Zeichen. In der Datenbank liegt nur
der SHA-256, angezeigt wird der Schlüssel einmal im Flash, wie beim
Einladungslink. Er kann nur eintragen. Der Fremdschlüssel `(family_id,
user_id)` zeigt im Verbund auf `family_user` (R-03): Wer die Familie verlässt,
nimmt seine Schlüssel mit. Anlegen und Widerrufen dürfen nur Owner und Admin
(höchstens 10 aktive), beides steht im Aktivitätsprotokoll.

**Abweichung vom Plan:** `shopping_list_items` hat keine Spalte `created_by`.
Wer per Zuruf eingetragen hat, steht deshalb im Aktivitätsprotokoll
(`list.zuruf`, mit Artikeln und Gerät) statt am Eintrag. Eine neue Spalte nur
dafür lohnte sich nicht.

**Doppelte Meldungen.** Home Assistant schickt den Zeitstempel des
Alexa-Satzes als `kennung`. Ist sie gleich der zuletzt verarbeiteten, kommt
`"doppelt": true` zurück und es wird nichts eingetragen. Der Schlüssel wird
dazu gesperrt gelesen (`lockForUpdate`).

**Bremsen.** 20 Zurufe je Schlüssel und Minute; 10 Fehlversuche je Adresse
und Minute, danach 429. Ungültige, widerrufene und fehlende Schlüssel geben
alle dieselbe Antwort 401.

## Home Assistant

### Paket `/config/packages/wocheneinkauf.yaml`

```yaml
rest_command:
  wocheneinkauf_zuruf:
    url: https://brezing.info/api/zuruf
    method: post
    headers:
      Authorization: !secret wocheneinkauf_schluessel
      Accept: application/json
    content_type: application/json
    payload: '{{ {"text": text | string, "kennung": kennung | string, "geraet": geraet | string} | to_json }}'
    timeout: 15
```

`| string` im Payload ist nötig: Home Assistant macht aus dem gerenderten
`kennung` (Alexas Zeitstempel) wieder eine Zahl, und eine Zahl lehnt die App
mit 422 ab („kennung muss Text sein“). Aufgefallen beim ersten echten Zuruf.

In `secrets.yaml` steht `wocheneinkauf_schluessel: "Bearer <Schlüssel>"`.
Solange dort der Platzhalter steht, antwortet die App mit 401. Weil
`rest_command` vorher nirgends benutzt wurde, braucht Home Assistant beim
ersten Mal einen Neustart; danach genügt `rest_command.reload`.

### Automation „Einkaufsliste an Wocheneinkauf“

- **Auslöser:** Zustandsänderung des Attributs `last_called_timestamp` an
  allen Geräten, die zuhören: Echos (Badezimmer, Dachgeschoss, Schlafzimmer,
  Florian, Oliver, Danielas Echo Spot), Polk, Fire TV Cube, die Fire-Tablets
  und die Alexa-App auf dem iPhone. Nicht dabei sind die Lautsprechergruppen
  (Überall, Erdgeschoss, Kinder, Alarm), die Windows-Apps, Fernseher und
  Kopfhörer.
- **Bedingung:** `last_called` ist `true` (nur das Gerät, das gemeint war,
  sonst melden mehrere), und `last_called_summary` enthält „liste“.
- **Aktion:** `rest_command.wocheneinkauf_zuruf` mit `text`, `kennung`
  (Zeitstempel) und `geraet` (Name des Geräts), `continue_on_error`. Ist die
  Antwort nicht 200, geht eine Benachrichtigung an `notify.mobile_app_mhandy`.
  Über den Echo wird nichts angesagt, denn Alexa hat schon „hinzugefügt“
  gesagt.
- **Modus** `queued`, damit zwei Sätze kurz hintereinander nicht verloren gehen.

## Tests

- `tests/Unit/ListCommandMatcherTest.php`: 22 Sätze. Dazu gehören alle
  Auftragsformen, „alexa“ und „bitte“ davor, Groß- und Kleinschreibung,
  „einkaufs liste“ getrennt, außerdem Fragen, Vorlesen, Löschen, „nimm … von“,
  die To-do-Liste und ein leerer Satz.
- `tests/Feature/Einkaufsliste/ZurufTest.php`, 17 Tests. Geprüft wird:
  - Eintragen mit Menge und `source = voice`, Katalogtrennung und
    -schreibweise, großer Anfangsbuchstabe, Addieren.
  - Eine doppelte Kennung trägt nichts ein, ein Satz ohne Auftrag ebenfalls.
  - Fehlender, falscher und widerrufener Schlüssel geben 401. Die Familie ist
    abgeschottet, auch vom Katalog der fremden Familie. Wer die Familie
    verlässt, verliert seine Schlüssel.
  - Beide Bremsen greifen, zu langer Text gibt 422, der Vermerk erscheint auf
    der Liste.
  - Verwaltung: Der Schlüssel wird einmal angezeigt und liegt nur als Hash
    vor; nur Owner und Admin dürfen ihn anlegen; Widerrufen funktioniert, ein
    fremder Schlüssel lässt sich nicht widerrufen.

## Bekannte Grenzen

- **Alexa Media Player ist inoffiziell.** Ändert Amazon etwas, bleibt
  `last_called_summary` leer, bis die Integration ein Update bekommt. Dann
  fällt nur der Zuruf aus.
- **Verzögerung** von einigen Sekunden bis etwa einer Minute.
- **„Nimm Milch von der Einkaufsliste“** hakt nichts ab; Löschen bleibt bei
  Alexa. Das war eine bewusste Entscheidung: Ein verhörtes „nimm …“
  soll nichts stillschweigend abhaken.

## Abschluss-Check

- [x] Alle Tests grün
- [x] Release 1.4.0, STRATO mit Migration
- [x] Home Assistant: Paket, Platzhalter in `secrets.yaml`, Automation
      (ausgeschaltet bis zum Schlüssel)
- [ ] Schlüssel auf der Familienseite anlegen, in `secrets.yaml` eintragen,
      Home Assistant neu starten, Automation einschalten
- [ ] Echter Zuruf an einem Echo
