<?php

namespace App\Modules\ShoppingList\Services;

use Illuminate\Support\Str;

/**
 * Erkennt in einem an Alexa gerichteten Satz den Wunsch, etwas auf die
 * Einkaufsliste zu setzen, und gibt nur die Artikel zurück:
 * "setze milch und eier auf die einkaufsliste" -> "milch und eier".
 *
 * Alexa Media Player liefert den Satz klein geschrieben und ohne
 * Satzzeichen. Home Assistant schickt nur Sätze, in denen "liste" vorkommt;
 * hier wird genauer hingesehen, denn nicht jeder davon ist ein Auftrag:
 * "was steht auf der einkaufsliste" ist eine Frage, "lösche milch von der
 * einkaufsliste" ein Löschwunsch. Beides bleibt bei Alexa.
 *
 * Im Zweifel null: Ein verpasster Zuruf steht noch auf Amazons Liste; ein
 * falsch verstandener ("einkaufsliste vorlesen") stünde als Artikel auf
 * unserer.
 */
class ListCommandMatcher
{
    /** "einkaufsliste" oder kurz "liste", mit oder ohne Artikel davor. */
    protected const LISTE = '(?:die\s+|der\s+|meine\s+|meiner\s+|unsere\s+|unserer\s+)?(?:einkaufs\s?)?liste';

    /** Was am Satzende nach der Liste noch kommen darf. */
    protected const NACHSATZ = '(?:\s+(?:hinzu|dazu|ein|setzen|schreiben|hinzufügen|hinzufuegen|bitte))*';

    /** Satzanfänge, die keine Aufträge zum Eintragen sind. */
    protected const KEIN_AUFTRAG = [
        'was', 'wie', 'welche', 'welches', 'ist', 'steht', 'hab', 'habe', 'haben', 'lies', 'lese', 'zeig', 'zeige',
        'lösch', 'lösche', 'loesche', 'entfern', 'entferne', 'streich', 'streiche', 'leere', 'leer',
        'öffne', 'oeffne', 'erstelle', 'teile', 'schick', 'schicke', 'sende',
    ];

    /** Verben, die einen Eintrag einleiten. */
    protected const VERBEN = 'setz|setze|schreib|schreibe|pack|packe|tu|tue|trag|trage|notier|notiere|füg|füge|fueg|fuege|nimm|leg|lege|gib|ergänze|ergaenze';

    public function match(string $satz): ?string
    {
        $satz = Str::squish(Str::lower(trim($satz)));
        $satz = preg_replace('/^(?:alexa|hey alexa|echo|computer)\s+/u', '', $satz) ?? $satz;
        $satz = preg_replace('/^bitte\s+/u', '', $satz) ?? $satz;
        $satz = rtrim($satz, ' .!?');

        if ($satz === '' || ! preg_match('/\bliste\b|einkaufsliste/u', $satz)) {
            return null;
        }

        $erstes = explode(' ', $satz, 2)[0];
        if (in_array($erstes, self::KEIN_AUFTRAG, true)) {
            return null;
        }

        // Abnehmen ist kein Auftrag zum Eintragen: "nimm milch von der liste".
        if (preg_match('/\s(?:von|aus)\s+'.self::LISTE.'\b/u', $satz)) {
            return null;
        }

        $muster = [
            // "setze milch auf die einkaufsliste", "füge milch zur einkaufsliste hinzu"
            '/^(?:'.self::VERBEN.')\s+(?P<artikel>.+?)\s+(?:auf|zu|zur|in|an)\s+'.self::LISTE.self::NACHSATZ.'$/u',
            // "milch auf die einkaufsliste", "milch auf die einkaufsliste setzen"
            '/^(?P<artikel>.+?)\s+(?:auf|zur|in)\s+'.self::LISTE.self::NACHSATZ.'$/u',
            // "einkaufsliste milch", "zur einkaufsliste milch hinzufügen"
            '/^(?:auf\s+|zur\s+|zu\s+)?'.self::LISTE.'\s+(?P<artikel>.+?)(?:\s+(?:hinzufügen|hinzufuegen|setzen|hinzu|dazu))?$/u',
        ];

        foreach ($muster as $regel) {
            if (preg_match($regel, $satz, $m)) {
                $artikel = trim($m['artikel']);

                return $this->sinnvoll($artikel) ? $artikel : null;
            }
        }

        return null;
    }

    /**
     * Was übrig bleibt, muss nach Artikeln aussehen: "einkaufsliste
     * vorlesen" darf nicht "vorlesen" auf die Liste setzen.
     */
    protected function sinnvoll(string $artikel): bool
    {
        if ($artikel === '' || mb_strlen($artikel) > 400) {
            return false;
        }

        $befehle = ['vorlesen', 'anzeigen', 'zeigen', 'öffnen', 'oeffnen', 'löschen', 'loeschen', 'leeren',
            'teilen', 'schicken', 'senden', 'aufrufen', 'abrufen', 'was', 'etwas', 'alles', 'nichts'];

        return ! in_array($artikel, $befehle, true);
    }
}
