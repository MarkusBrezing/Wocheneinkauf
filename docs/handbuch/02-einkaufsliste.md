# Die Einkaufsliste

*Seitenart: 🖥▤ PC und Tablet · Adresse: `/einkaufsliste`*

Die Hauptseite. Sie zeigt die **eine aktive Liste** der Familie. Mehr als eine gibt es nicht — alles andere ist Archiv.

## Artikel aufschreiben

Die Eingabe hat drei Felder, und ihre Reihenfolge hat einen Grund:

| Feld | Beispiel | Wozu |
|---|---|---|
| **Artikel** | Milch | Nur der Name — hier steht der Cursor, hier beginnt man |
| **Menge** | `2 l`, `500g`, `1-2` | Alles Zahlenhafte |
| **Warengruppe** | Milchprodukte | Setzt ein gewählter Vorschlag selbst — steht deshalb hinten |

### Die Vorschläge

Schon beim Hineinklicken öffnet sich unter dem Artikelfeld eine Liste mit Vorschlägen aus dem Artikelkatalog. Die besten Treffer stehen oben: zuerst der genaue Name, dann Namen, die so beginnen, dann Namen, in denen ein Wort so beginnt — „sahne" findet *Saure Sahne* und *Schlagsahne*.

Gefunden wird auch, was nicht ganz genau getippt ist:

- **ohne Akzente und Umlaute:** „creme" findet *Crème fraîche*, „kaese" den *Frischkäse*,
- **in Ein- und Mehrzahl:** „tomate" findet *Tomaten*,
- **mit einem Tippfehler:** „jogurt" findet *Naturjoghurt* — aber nur, wenn sonst nichts passt.

Jede Zeile zeigt rechts die **Warengruppe** des Artikels. Steht er schon offen auf der Liste, steht dort außerdem **steht drauf** mit der Menge — dann reicht es, die Menge zu ergänzen.

Wählen Sie einen Vorschlag mit Klick oder mit **↓** und **Enter**. Die Anwendung trägt dann die Warengruppe ein, zeigt die übliche Einheit des Artikels im Mengenfeld und springt dorthin; ein zweites **Enter** setzt den Artikel auf die Liste. Unter der Eingabe steht, woher der Eintrag kommt: *Aus dem Katalog* oder *Neu*.

Die letzte Zeile heißt immer **„…" neu aufschreiben**. Sie ist für Artikel, die es im Katalog nicht gibt; der Eintrag kommt dann ohne Katalogbezug auf die Liste und wird nach Stichworten einsortiert (siehe Kapitel *Artikel und Warengruppen*).

### Warengruppe von Hand

Die Warengruppe darf auf „automatisch" bleiben. Wählen Sie selbst eine, stehen deren Artikel in den Vorschlägen oben; Treffer aus anderen Warengruppen erscheinen darunter, statt zu verschwinden. Ohne getippten Namen zeigt die Liste dann alle Artikel der Gruppe.

Die Menge darf leer bleiben. Erkannt werden nur **bekannte Einheiten** (g, kg, ml, l, Stück, Packung, Dose, Bund …).

> **Alles in einem Feld?** Wer aus Gewohnheit „2 l Milch" ins Artikelfeld tippt, bekommt weiterhin das Richtige — gelesen wird beides gleich. Auch `1-2 Zwiebeln, rote` funktioniert: Der Teil hinter dem Komma wird zur Notiz.

## Mehrere auf einmal — auch per Sprache

Unter der Eingabe steht **Mehrere auf einmal — auch per Sprache**. Dort schreiben oder sprechen Sie einen ganzen Satz:

> 2 Liter Milch, drei Zwiebeln und ein halbes Kilo Mehl

**Prüfen** zeigt, was daraus wird — eine Zeile je Artikel, mit Menge, Warengruppe und dem Hinweis **steht drauf**, wenn der Artikel schon offen auf der Liste steht. Menge und Name lassen sich dort noch ändern, ein Häkchen weg nimmt die Zeile heraus. Erst **Alle … auf die Liste** trägt ein. Steht ein Artikel schon drauf, werden die Mengen addiert, wie bei der Einzeleingabe.

Was verstanden wird:

| Gesagt oder getippt | wird zu |
|---|---|
| „Milch, Eier und Butter“ | drei Artikel — getrennt an Komma, „und“, „sowie“ |
| „zwei Liter Milch“, „fünfhundert Gramm Hack“ | `2 l` Milch, `500 g` Hack |
| „ein halbes Kilo Mehl“, „eineinhalb Liter Saft“ | `0,5 kg`, `1,5 l` |
| „ein paar Äpfel“, „ein Dutzend Eier“ | `2`, `12` |
| „ein Pfund Hack“ | `500 g` — das Pfund kennt die Liste nicht als Einheit |
| „Wir brauchen noch Milch bitte“ | Milch — Füllwörter fallen weg |
| „Milch Eier Butter“ (ohne Pausen) | drei Artikel — aber nur, wenn jedes Wort ein Artikel im Katalog ist |

Höchstens 30 Artikel auf einmal.

### Der Mikrofonknopf

Neben **Auf die Liste** steht ein Knopf mit Mikrofon. Ein Druck, sprechen, fertig — der Knopf leuchtet rot, solange er zuhört, und hört nach dem Satz von selbst auf. Danach erscheint die Vorschau.

- **Beim ersten Mal** fragt die Anwendung nach: Die Erkennung übernimmt der Browser, und **Chrome schickt die Aufnahme dazu an Google, Edge an Microsoft, Safari an Apple**. Die Anwendung selbst bekommt nur den erkannten Text. Danach fragt der Browser, ob die Seite das Mikrofon benutzen darf.
- **Kein Knopf zu sehen?** Firefox kann keine Sprache erkennen, dort fehlt er. Er fehlt auch, wenn die Seite nicht über `https://` aufgerufen wird.
- **Ohne Mikrofonknopf** geht es trotzdem: Am Handy hat die Tastatur eine eigene Diktiertaste (Mikrofon unten auf der Tastatur). Damit ins Feld *Mehrere auf einmal* sprechen und **Prüfen** drücken. Diktiert wird dann vom Hersteller der Tastatur, nicht vom Browser.

### Per Alexa

Ist in der Familie Home Assistant eingerichtet (siehe *Familie, Konto und Daten*), kommt auch an, was Sie einem Echo sagen:

- „Alexa, setze Milch und Eier auf die Einkaufsliste“
- „Alexa, füge zwei Liter Apfelsaft zur Einkaufsliste hinzu“
- „Alexa, Brot auf die Einkaufsliste“

Es gibt **keine Vorschau** — die Artikel stehen nach einigen Sekunden direkt auf der Liste, mit dem Vermerk **· Alexa**. Hat Alexa sich verhört, korrigieren oder löschen Sie den Eintrag wie jeden anderen. Gleiche Artikel werden addiert. Fragen („Was steht auf der Einkaufsliste?“) und Löschwünsche („Lösche Milch von der Einkaufsliste“) bleiben bei Alexa.

Alexa schreibt die Artikel außerdem auf **Amazons eigene Einkaufsliste**. Die lässt sich in der Alexa-App gelegentlich leeren; mit dem Wocheneinkauf hat sie nichts zu tun.

## Zusammenführen statt doppeln

Steht ein Artikel bereits **offen** auf der Liste, werden die Mengen addiert statt eine zweite Zeile anzulegen. Aus „1 l Milch" plus „2 l Milch" wird „3 l Milch".

Addiert wird nur bei **gleicher Einheit**. „1 l Milch" und „1 Packung Milch" ergeben sonst eine falsche Zahl; die zweite Angabe landet deshalb in der Notiz. Bereits abgehakte Einträge werden nie mit neuen zusammengeführt — Sie haben sie ja schon im Wagen.

## Die Gliederung

Die Liste ist nach **Regalbereichen des gewählten Marktes** gegliedert, in der Reihenfolge, in der man durch den Laden geht. Ohne gewählten Markt gliedert sie nach Warengruppen. Abgehaktes sinkt innerhalb seines Abschnitts nach unten, bleibt aber sichtbar.

Jeder Abschnitt ist **klappbar** und steht offen, solange etwas fehlt; rechts im Kopf steht, wie viele Artikel darin noch offen sind. Ein Abschnitt, in dem alles abgehakt ist, **klappt von selbst zu** und tritt zurück — er steht ja schon im Wagen.

Am Ende steht gegebenenfalls der Abschnitt **„Gibt es hier nicht"** — Artikel, die im gewählten Markt nicht erhältlich sind (siehe Kapitel *Märkte*).

## Was Sie mit einem Eintrag tun können

Die Liste ist bewusst eng gesetzt — je mehr Artikel ohne Scrollen sichtbar sind, desto weniger muss man suchen. Jede Zeile zeigt Haken, Menge, Artikel; ganz rechts sitzt **bearbeiten**, weit weg vom Haken, der tausendmal häufiger getroffen wird.

| Handlung | Wirkung |
|---|---|
| **Abhaken** | Merkt sich, wer wann abgehakt hat |
| **bearbeiten** | Klappt eine Zeile mit Warengruppe, Menge, Artikel und Notiz auf |
| **Warengruppe ändern** | Verschiebt den Eintrag in einen anderen Abschnitt |
| **Löschen** | Andere Geräte bekommen die Löschung beim Abgleich mit |

## Markt umschalten

Über der Liste wählen Sie den Markt. Das ändert **nur die Sortierung**, nie die Einträge. Dieselbe Liste sieht im Discounter anders aus als im Supermarkt — sie enthält aber dasselbe.

## Drucken und teilen

**Drucken** öffnet dieselbe Liste ohne Bedienelemente. Dort finden Sie auch eine Fassung als reinen Text zum Kopieren in eine Nachricht.

## Einkauf abschließen

**Einkauf beenden** archiviert die Liste und legt eine neue an. Nicht abgehakte Artikel kommen dabei auf die neue Liste — sie haben ja gefehlt. Im Archiv bleibt sichtbar, was gefehlt hat.

Wenn eine Standardvorlage hinterlegt ist, wird sie anschließend auf die neue Liste gesetzt. Die Reihenfolge ist wichtig und von der Anwendung so gewollt: erst die fehlenden Artikel, dann die Vorlage — sonst stünde manches doppelt da.
