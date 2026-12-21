# Familie, Konto und Daten

*Seitenart: 🖥 PC · Adressen: `/familie`, `/konto`*

## Familieneinstellungen

| Einstellung | Wirkung |
|---|---|
| **Name** | Steht oben rechts und in Einladungen |
| **Wochenbeginn** | Erster Tag der Planwoche (voreingestellt Samstag) |
| **Zeitzone, Sprache** | Gelten für die ganze Familie |

Der Wochenbeginn gehört zur Familie und nicht zum Konto: Eine Einkaufsliste ergibt nur in *einer* Zeitrechnung Sinn.

## Mitglieder

Die Mitgliederliste zeigt alle mit ihrer Rolle. Rollen lassen sich ändern, Mitglieder entfernen.

> Der **letzte Inhaber** kann nicht entfernt werden. Sonst gäbe es Daten ohne Zuständige.

Wer eine Familie verlässt, verliert den Zugriff auf deren Daten. Die Daten selbst bleiben der Familie — sie gehören ihr, nicht der Person.

## Alexa über Home Assistant

„Alexa, setze Milch und Eier auf die Einkaufsliste“ — und beides steht kurz darauf auch hier. Das geht, wenn im Haus **Home Assistant** mit der Integration **Alexa Media Player** läuft: Home Assistant liest mit, was an den Echos gesagt wird, und reicht Sätze mit „Liste“ an den Wocheneinkauf weiter.

**Einrichten** (Inhaber oder Admin):

1. Unter **Familie → Alexa über Home Assistant** einen Schlüssel anlegen. Er wird **genau einmal** angezeigt — gleich kopieren.
2. In Home Assistant in die Datei `secrets.yaml` die Zeile eintragen, die die Seite dazu anzeigt:
   `wocheneinkauf_schluessel: "Bearer …"`
3. Home Assistant **einmal neu starten** (später, bei einem neuen Schlüssel, genügt unter **Werkzeuge → YAML** „REST-Befehle“ neu laden) und die Automation **„Einkaufsliste an Wocheneinkauf“** einschalten.

Gebraucht werden in Home Assistant außerdem ein REST-Befehl `wocheneinkauf_zuruf` und eben diese Automation; wie sie aussehen, steht in `docs/Alexa-Zuruf.md`.

**Gut zu wissen:**

- Eingetragen wird **im Namen der Person, die den Schlüssel angelegt hat**. Verlässt sie die Familie, verfällt ihr Schlüssel.
- Der Schlüssel kann nur **eintragen** — nicht lesen, nicht löschen. Wird er bekannt: **Widerrufen**, neuen anlegen.
- Die Liste unter *Zuletzt benutzt* zeigt, wann Home Assistant zuletzt etwas geschickt hat.

## Ihr Konto

Unter **Konto** ändern Sie Name, E-Mail-Adresse und Passwort. Außerdem finden Sie dort zwei Dinge, die Ihnen die Datenschutz-Grundverordnung zusichert:

- **Auskunft.** Ein vollständiger Export Ihrer Daten als Datei — auf Knopfdruck, ohne Anfrage an irgendwen.
- **Löschung.** Das Konto lässt sich jederzeit und ohne Begründung löschen.

Sind Sie der letzte Inhaber einer Familie, fragt die Anwendung, was mit ihr geschehen soll: übergeben oder mitlöschen.

## Was die Anwendung *nicht* tut

Kein Tracking, keine Analysewerkzeuge, keine Werbung, keine Inhalte von fremden Servern — auch keine Schriften von Google. Deshalb gibt es auch kein Einwilligungsbanner: Es werden nur zwei technisch notwendige Cookies gesetzt (Sitzung und Formularschutz).

Auf dem Handy kann der Browser die zuletzt geöffnete Einkaufsliste zwischenspeichern, damit sie ohne Empfang lesbar bleibt. Diese Daten liegen ausschließlich auf Ihrem Gerät und werden beim Abmelden gelöscht.

Ausführlich steht das in der [Datenschutzerklärung](/datenschutz).
