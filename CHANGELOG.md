# Änderungen

Was sich von Version zu Version geändert hat — und vor allem, **was beim
Aktualisieren zu tun ist**. Wer eine Installation betreibt, liest vor jedem
Update den Abschnitt *Beim Aktualisieren* jeder Version zwischen der
installierten und der neuen. Der Ablauf selbst steht in
[`docs/Installation.md`](docs/Installation.md#aktualisieren).

Die Versionsnummer sagt, wie viel Aufmerksamkeit ein Update braucht:

| Stelle | Beispiel | Bedeutung |
|---|---|---|
| dritte | 1.1.0 → 1.1.1 | Fehlerbehebung. Keine Migration, keine neue Einstellung |
| zweite | 1.1.0 → 1.2.0 | Neue Funktionen. Kann Migrationen mitbringen — steht dann dabei |
| erste | 1.x → 2.0.0 | Etwas ändert sich so, dass Handarbeit nötig ist. Steht ausdrücklich dabei |

Jede Version ist ein Git-Tag (`v1.1.0`) und ein Release auf GitHub.

---

## 1.4.1 · 21.12.2026

### Beim Aktualisieren

- Nur eine Datei: `app/Http/Controllers/ZurufController.php`. Keine Migration,
  kein Cache-Befehl nötig; OPcache braucht etwa eine Minute.

### Behoben

- **Zuruf per Alexa:** Home Assistant schickt die Kennung (Alexas Zeitstempel)
  als Zahl, auch mit `| string` in der Automation. Die App hat das mit 422
  abgelehnt, der Zuruf ging verloren. Eine Zahl wird jetzt als Text
  übernommen. Wer den REST-Befehl aus 1.4.0 schon eingerichtet hat, muss nichts
  ändern; die verbesserte Fassung steht in `docs/Alexa-Zuruf.md`.

---

## 1.4.0 · 21.12.2026

### Beim Aktualisieren

- **Eine Migration:** `php artisan migrate --force` (bei STRATO `php -q artisan …`).
  Sie legt die Tabelle `family_access_keys` an und erweitert
  `shopping_list_items.source` um den Wert `voice`. Vorher die Datenbank sichern.
- `php artisan route:cache` und `view:clear` — neue Routen und Ansichten.
- `docs/handbuch/` und die **Datenschutzerklärung** (Abschnitt 6, neuer Absatz
  *Zuruf über Alexa und Home Assistant*) haben sich geändert.
- Neuer Eingang `POST /api/zuruf` **ohne Sitzung**. Er nimmt nur Anfragen mit
  einem Zugangsschlüssel an. Wer vor der Anwendung einen Filter für `api/`
  betreibt, lässt diesen Pfad durch.

### Neu

- **Einkaufsliste per Alexa:** „Alexa, setze Milch und Eier auf die
  Einkaufsliste“ landet über Home Assistant (mit Alexa Media Player) auch auf
  der Wocheneinkaufsliste — ohne Vorschau, gekennzeichnet mit „· Alexa“.
  Fragen und Löschwünsche bleiben bei Alexa. Alexas klein geschriebener Text
  bekommt die Schreibweise aus dem Artikelkatalog.
- **Zugangsschlüssel je Familie** auf der Familienseite (Inhaber und Admin):
  wird einmal angezeigt, gespeichert ist nur sein Hash, widerrufbar. Ein
  Schlüssel kann nur eintragen, nicht lesen oder löschen.
- Home-Assistant-Seite (REST-Befehl und Automation) in `docs/Alexa-Zuruf.md`.

---

## 1.3.0 · 21.12.2026

### Beim Aktualisieren

- Keine Migration, keine neue Einstellung.
- `php artisan view:clear` — neue und geänderte Ansichten.
- `docs/handbuch/` und die **Datenschutzerklärung** haben sich geändert: Sie
  hat einen neuen Abschnitt 6 *Spracheingabe*, die folgenden Abschnitte
  rücken eine Nummer weiter. Wer die Datenschutzerklärung anderswo verlinkt
  oder zitiert, prüft die Nummern.
- Neue Kopfzeile `Permissions-Policy: microphone=(self), camera=(), geolocation=()`.
  Wer eine eigene Kopfzeile dieses Namens in der `.htaccess` setzt, gleicht
  sie ab — sonst gilt die strengere, und der Mikrofonknopf bleibt stumm.

### Neu

- **Mehrere Artikel auf einmal:** Auf der Einkaufsliste nimmt das Feld
  *Mehrere auf einmal* einen ganzen Satz — „2 Liter Milch, drei Zwiebeln und
  ein halbes Kilo Mehl". Eine Vorschau zeigt je Artikel Menge, Warengruppe und
  ob er schon draufsteht; eingetragen wird nur, was dort angehakt bleibt.
  Zahlwörter, „und", Füllwörter und das Pfund werden verstanden.
- **Spracheingabe:** Ein Mikrofonknopf auf der Listenseite und in der
  Fußleiste der Einkaufsansicht. Die Erkennung macht der Browser (Chrome,
  Edge, Safari; nicht Firefox) — mit Hinweis beim ersten Gebrauch, dass die
  Aufnahme dazu an dessen Hersteller geht. Ohne den Knopf funktioniert die
  Diktiertaste der Handytastatur im Feld *Mehrere auf einmal*.

---

## 1.2.0 · 19.10.2026

### Beim Aktualisieren

- **Eine Migration:** `php artisan migrate --force`. Sie ergänzt die Spalte
  `is_provisional` in `users`; alle vorhandenen Konten bekommen `false`.
- **Neue Einstellung `REGISTRIERUNG_OFFEN`** in der `.env`, Vorgabe `true` —
  ohne Eintrag bleibt alles, wie es war. Nutzt nur die eigene Familie die
  Installation: `REGISTRIERUNG_OFFEN=false`, dann `php artisan config:cache`.
- `config:cache` wie bei jedem Update: Es gibt eine neue
  Konfigurationsdatei (`config/registrierung.php`). Fehlt der Lauf, gelten die
  Vorgaben — offene Registrierung —, und `REGISTRIERUNG_OFFEN=false` wirkt
  erst nach dem Lauf.
- `docs/handbuch/` hat sich geändert.
- **Reste früherer Bot-Anmeldungen räumt das Update nicht ab.** Die
  Automatik greift nur bei Konten, die nach dem Update entstehen. Wer schon
  Bots hatte: Familien ohne Mitglied zeigt

  ```sql
  SELECT f.id, f.name, f.created_at FROM families f
  LEFT JOIN family_user fu ON fu.family_id = f.id
  WHERE fu.family_id IS NULL;
  ```

  Stehen dort nur Bot-Familien, entfernt sie dieselbe Abfrage mit
  `DELETE f FROM families f` statt `SELECT …` — Warengruppen, Regeln und
  Markt folgen über die Fremdschlüssel. Noch vorhandene unbestätigte Konten
  zeigt `SELECT id, email, created_at FROM users WHERE email_verified_at IS NULL;`
  — Vorsicht, dazu gehören auch echte Konten, die gerade ihre Adresse geändert
  haben.

### Neu

- **Schutz der Registrierung gegen Bots**, ohne fremde Dienste — kein
  reCAPTCHA, kein Einwilligungsbanner:
  - ein unsichtbares Feld, das nur Bots ausfüllen,
  - eine Mindestzeit fürs Ausfüllen, verschlüsselt im Formular,
  - höchstens drei neue Konten je Stunde und IP-Adresse; Fehlversuche zählen
    nicht.
- **Registrierung schließen:** Mit `REGISTRIERUNG_OFFEN=false` entstehen neue
  Konten nur noch über eine Einladung. Startseite und Anmeldung zeigen dann
  kein „Konto anlegen" mehr, `/register` einen Hinweis statt des Formulars.
- **Unbestätigte Konten verschwinden nach sieben Tagen**, samt der Familie,
  die bei der Registrierung entstanden ist. Wer über eine Einladung kam,
  nimmt die Familie nicht mit. Wer seine Adresse ändert und die neue noch
  nicht bestätigt hat, ist nicht betroffen. Aufgeräumt wird bei jeder
  Registrierung und Anmeldung — einen Cron braucht es nicht.
- Datenschutzerklärung, Abschnitt Speicherdauer, nennt die Löschfrist.

---

## 1.1.0 · 17.10.2026

### Beim Aktualisieren

- **Eine Migration:** `php artisan migrate --force`. Sie ergänzt die Spalte
  `is_offer` in `shopping_list_items`; vorhandene Einträge werden zu „kein
  Angebot".
- Keine neuen Abhängigkeiten, keine neue Einstellung in der `.env`.
- `docs/handbuch/` hat sich geändert. Wer per FTP hochlädt, nimmt den Ordner
  mit — er ist Laufzeitbestandteil, nicht Dokumentation.

### Neu

- **Artikeleingabe mit eigener Vorschlagsliste.** Die Liste öffnet sich schon
  beim Hineinklicken und sortiert nach Passung statt nach Alphabet. Sie findet
  ohne Akzente und Umlaute, in Ein- und Mehrzahl und mit einem Tippfehler.
  Jede Zeile zeigt die Warengruppe und „steht drauf", wenn der Artikel schon
  offen auf der Liste steht. Ein gewählter Vorschlag setzt die Warengruppe und
  springt zur Menge; die letzte Zeile, „… neu aufschreiben", macht sichtbar,
  wann ein Eintrag ohne Katalogbezug entsteht. Die Felder stehen jetzt in der
  Reihenfolge Artikel, Menge, Warengruppe.
- **Aktionsangebote markieren.** Ein Häkchen „Angebot" in der Eingabe; die
  Marke erscheint in der Liste, in der Einkaufsansicht auf dem Telefon und in
  der Druckansicht.

### Behoben

- **Wochenplan:** Ein Doppelklick auf „Vorschlag annehmen" brach mit dem
  MariaDB-Fehler 1020 ab („Record has changed since last read"). Betroffen
  sind Server mit MariaDB 11.6 oder neuer, die `innodb_snapshot_isolation`
  standardmäßig einschalten.

### Dokumentation

- Dieses Änderungsprotokoll, Versionsnummern und ein ausführlicher Abschnitt
  *Aktualisieren* in der Installationsanleitung.

---

## 1.0.0 · 15.10.2026

Die erste veröffentlichte Fassung, samt Installationsanleitung für den eigenen
Server. Wer vor dem 17.10.2026 installiert hat, steht auf diesem Stand oder
einem Zwischenstand auf dem Weg zu 1.1.0 und folgt beim Update den Hinweisen
zu 1.1.0. Eine Migration, die schon gelaufen ist, führt `migrate` kein zweites
Mal aus.
