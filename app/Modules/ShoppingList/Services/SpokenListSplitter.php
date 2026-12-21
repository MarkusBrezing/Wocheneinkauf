<?php

namespace App\Modules\ShoppingList\Services;

use App\Modules\ShoppingList\Data\Units;
use Closure;
use Illuminate\Support\Str;

/**
 * Zerlegt einen gesprochenen (oder diktierten) Satz in Eingabezeilen:
 * "Zwei Liter Milch, drei Zwiebeln und ein halbes Kilo Mehl" wird zu
 * "2 Liter Milch", "3 Zwiebeln", "0,5 Kilo Mehl".
 *
 * Die Zeilen gehen danach unveraendert durch den ItemTextParser. Dieser
 * Dienst macht nur das, was der Parser bei getippter Eingabe nicht braucht
 * und auch nicht tun darf:
 *
 * - Er trennt an Komma, "und" und Punkt. Im ItemTextParser leitet das Komma
 *   eine Notiz ein ("Brot, aufgebacken") -- getippt ist das gewollt. Die
 *   Spracherkennung setzt Kommas aber zwischen Aufzaehlungsglieder; liefe der
 *   Satz direkt in den Parser, waeren "Zwiebeln und Butter" die Notiz zur Milch.
 * - Er macht aus Zahlwoertern Ziffern. Getippt schreibt niemand "zwei".
 * - Er wirft Fuellwoerter weg: "Wir brauchen noch Milch".
 *
 * Leitgedanke wie beim Parser: im Zweifel nicht trennen. Ein Artikel zu viel
 * in einer Zeile ist in der Vorschau mit einem Blick zu sehen und zu
 * korrigieren; drei falsch zerschnittene Zeilen sind laestiger.
 */
class SpokenListSplitter
{
    /** Mehr Zeilen nimmt auch der Mehrfach-Eintrag nicht an. */
    public const HOECHSTENS = 30;

    /** Woerter, die eine Aufzaehlung trennen. */
    protected const TRENNWOERTER = ['und', 'sowie', 'plus', 'außerdem', 'ausserdem'];

    /** Vor einer Zahl hinter diesen Woertern wird nicht getrennt: "Brot für 2 Tage". */
    protected const BINDEWOERTER = ['für', 'fuer', 'mit', 'ohne', 'zu', 'von', 'à', 'a', 'je', 'pro', 'type', 'typ', 'nr'];

    /**
     * Fuellwoerter am Anfang eines Satzes oder Gliedes. Die Reihenfolge ist
     * egal: Sie werden so lange vorn abgezogen, bis keines mehr passt.
     */
    protected const FUELLWOERTER_VORN = [
        'bitte', 'wir', 'ich', 'brauchen', 'brauche', 'braucht', 'benötigen', 'benötige',
        'kauf', 'kaufe', 'kaufen', 'schreib', 'schreibe', 'notier', 'notiere', 'setz', 'setze',
        'mal', 'auf', 'noch', 'auch', 'dann', 'also', 'und', 'außerdem', 'ausserdem', 'dazu',
        'der', 'die', 'das', 'den', 'dem', 'etwas', 'bisschen',
    ];

    /** Fuellwoerter am Ende: "Milch bitte", "Brot auf die Liste". */
    protected const FUELLWOERTER_HINTEN = ['bitte', 'kaufen', 'mitbringen', 'besorgen', 'noch', 'auch', 'dazu'];

    protected const EINER = [
        'ein' => 1, 'eins' => 1, 'eine' => 1, 'einen' => 1, 'einem' => 1, 'einer' => 1,
        'zwei' => 2, 'zwo' => 2, 'drei' => 3, 'vier' => 4, 'fünf' => 5, 'fuenf' => 5,
        'sechs' => 6, 'sieben' => 7, 'acht' => 8, 'neun' => 9,
    ];

    protected const ZEHNER = [
        'zwanzig' => 20, 'dreißig' => 30, 'dreissig' => 30, 'vierzig' => 40,
        'fünfzig' => 50, 'fuenfzig' => 50, 'sechzig' => 60, 'siebzig' => 70,
        'achtzig' => 80, 'neunzig' => 90,
    ];

    protected const BIS_NEUNZEHN = [
        'zehn' => 10, 'elf' => 11, 'zwölf' => 12, 'zwoelf' => 12, 'dreizehn' => 13,
        'vierzehn' => 14, 'fünfzehn' => 15, 'fuenfzehn' => 15, 'sechzehn' => 16,
        'siebzehn' => 17, 'achtzehn' => 18, 'neunzehn' => 19,
    ];

    /**
     * Mengen, die keine Zahl sind. Der Schluessel darf aus mehreren Woertern
     * bestehen; die laengsten werden zuerst versucht.
     */
    protected const MENGENWOERTER = [
        'ein halbes' => '0,5', 'eine halbe' => '0,5', 'einen halben' => '0,5',
        'halbes' => '0,5', 'halbe' => '0,5', 'halben' => '0,5', 'halb' => '0,5',
        'ein viertel' => '0,25', 'viertel' => '0,25',
        'eineinhalb' => '1,5', 'anderthalb' => '1,5',
        'zweieinhalb' => '2,5', 'dreieinhalb' => '3,5',
        'ein paar' => '2', 'paar' => '2',
        'ein dutzend' => '12', 'dutzend' => '12',
        // Keine Menge, sondern ein Achselzucken: faellt weg.
        'ein bisschen' => '', 'ein wenig' => '', 'ein paar mal' => '',
    ];

    /**
     * @param  (Closure(string): bool)|null  $istKatalogartikel  Erkennt ein
     *                                                           einzelnes Wort als Artikel aus dem Katalog. Damit -- und nur
     *                                                           damit -- wird "Milch Eier Butter" ohne jedes Satzzeichen
     *                                                           getrennt. Ohne Katalog bleibt die Zeile, wie sie ist.
     * @return list<string>
     */
    public function split(string $satz, ?Closure $istKatalogartikel = null): array
    {
        $satz = Str::squish(str_replace(["\r", "\n", "\t"], ' ', $satz));

        if ($satz === '') {
            return [];
        }

        $zeilen = [];

        foreach ($this->anTrennernTeilen($satz) as $glied) {
            $woerter = $this->zahlenSetzen($this->fuellwoerterWeg($this->woerter($glied)));

            foreach ($this->anZahlenTeilen($woerter) as $teil) {
                foreach ($this->anKatalogTeilen($teil, $istKatalogartikel) as $zeile) {
                    $zeile = $this->pfundInGramm($zeile);

                    if ($zeile !== '') {
                        $zeilen[] = $zeile;
                    }
                }
            }
        }

        return array_slice($zeilen, 0, self::HOECHSTENS);
    }

    /**
     * Komma, Semikolon und Punkt trennen -- aber nicht zwischen Ziffern, sonst
     * wird "1,5 Liter Milch" zu "1" und "5 Liter Milch". Dazu die
     * Trennwoerter als ganze Woerter: "und" trennt, "Mundwasser" nicht.
     *
     * @return list<string>
     */
    protected function anTrennernTeilen(string $satz): array
    {
        $woerter = implode('|', array_map(fn ($w) => preg_quote($w, '/'), self::TRENNWOERTER));

        $teile = preg_split(
            '/\s*(?:(?<!\d)[,.;:!?]|[,.;:!?](?!\d))\s*|\s+(?:'.$woerter.')\s+/iu',
            ' '.$satz.' ',
        ) ?: [];

        return array_values(array_filter(array_map('trim', $teile), fn ($t) => $t !== ''));
    }

    /**
     * @return list<string>
     */
    protected function woerter(string $glied): array
    {
        return preg_split('/\s+/u', trim($glied), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * @param  list<string>  $woerter
     * @return list<string>
     */
    protected function fuellwoerterWeg(array $woerter): array
    {
        // "die Liste" am Ende: "Milch auf die Liste", "schreib Brot auf die Liste"
        $text = Str::lower(implode(' ', $woerter));
        foreach (['auf die liste setzen', 'auf die liste schreiben', 'auf die liste', 'auf den zettel'] as $endung) {
            if (Str::endsWith($text, ' '.$endung)) {
                $woerter = array_slice($woerter, 0, count($woerter) - count(explode(' ', $endung)));
                break;
            }
        }

        // Vorn: Fuellwoerter abziehen, aber nie das letzte Wort -- "Die Milch"
        // wird "Milch", "Noch" allein bleibt stehen und fliegt unten raus.
        // Ein Artikel vor einer Mengenangabe ("ein", "eine") ist keines.
        while (count($woerter) > 1 && in_array(Str::lower($woerter[0]), self::FUELLWOERTER_VORN, true)) {
            array_shift($woerter);
        }

        while (count($woerter) > 1 && in_array(Str::lower($woerter[count($woerter) - 1]), self::FUELLWOERTER_HINTEN, true)) {
            array_pop($woerter);
        }

        // Was nur aus Fuellwoertern besteht ("bitte", "noch"), ist kein Artikel.
        if (count($woerter) === 1) {
            $einzig = Str::lower($woerter[0]);
            if (in_array($einzig, self::FUELLWOERTER_VORN, true) || in_array($einzig, self::FUELLWOERTER_HINTEN, true)) {
                return [];
            }
        }

        return $woerter;
    }

    /**
     * Zahlwoerter werden Ziffern. "ein/eine/einen" nur am Anfang eines
     * Gliedes: "Brot für eine Woche" meint keine Menge.
     *
     * @param  list<string>  $woerter
     * @return list<string>
     */
    protected function zahlenSetzen(array $woerter): array
    {
        $ergebnis = [];
        $anzahl = count($woerter);

        for ($i = 0; $i < $anzahl; $i++) {
            // Mehrwortige Mengen zuerst: "ein halbes" vor "ein".
            $zwei = $i + 1 < $anzahl ? Str::lower($woerter[$i].' '.$woerter[$i + 1]) : null;
            if ($zwei !== null && isset(self::MENGENWOERTER[$zwei])) {
                if (self::MENGENWOERTER[$zwei] !== '') {
                    $ergebnis[] = self::MENGENWOERTER[$zwei];
                }
                $i++;

                continue;
            }

            $wort = Str::lower($woerter[$i]);

            if (isset(self::MENGENWOERTER[$wort])) {
                $ergebnis[] = self::MENGENWOERTER[$wort];

                continue;
            }

            $istArtikelwort = in_array($wort, ['ein', 'eine', 'einen', 'einem', 'einer'], true);
            $zahl = $istArtikelwort && $i > 0 ? null : $this->zahlwort($wort);

            $ergebnis[] = $zahl === null ? $woerter[$i] : (string) $zahl;
        }

        return $ergebnis;
    }

    /**
     * Ein deutsches Zahlwort bis 9999 als Zahl, sonst null.
     * "fünfhundert", "zweiundzwanzig", "tausendfünfhundert".
     */
    public function zahlwort(string $wort): ?int
    {
        $wort = Str::lower(trim($wort));

        if ($wort === '') {
            return null;
        }

        if (str_contains($wort, 'tausend')) {
            [$vorn, $hinten] = explode('tausend', $wort, 2);
            $faktor = $vorn === '' ? 1 : $this->unterTausend($vorn);
            $rest = $hinten === '' ? 0 : $this->unterTausend($hinten);

            return $faktor === null || $rest === null ? null : $faktor * 1000 + $rest;
        }

        return $this->unterTausend($wort);
    }

    protected function unterTausend(string $wort): ?int
    {
        if (str_contains($wort, 'hundert')) {
            [$vorn, $hinten] = explode('hundert', $wort, 2);
            $faktor = $vorn === '' ? 1 : $this->unterHundert($vorn);
            $rest = $hinten === '' ? 0 : $this->unterHundert($hinten);

            return $faktor === null || $rest === null ? null : $faktor * 100 + $rest;
        }

        return $this->unterHundert($wort);
    }

    protected function unterHundert(string $wort): ?int
    {
        if (isset(self::EINER[$wort])) {
            return self::EINER[$wort];
        }

        if (isset(self::BIS_NEUNZEHN[$wort])) {
            return self::BIS_NEUNZEHN[$wort];
        }

        if (isset(self::ZEHNER[$wort])) {
            return self::ZEHNER[$wort];
        }

        // "zweiundzwanzig": Einer + "und" + Zehner
        if (preg_match('/^(.+?)und(.+)$/u', $wort, $m)
            && isset(self::EINER[$m[1]], self::ZEHNER[$m[2]])) {
            return self::EINER[$m[1]] + self::ZEHNER[$m[2]];
        }

        return null;
    }

    /**
     * "2 Liter Milch 3 Zwiebeln" -- ohne Satzzeichen erkannt -- in zwei
     * Zeilen. Getrennt wird vor einer Zahl, wenn davor schon ein Name steht
     * und dahinter noch einer folgt. "Milch 2 Liter" bleibt so eine Zeile
     * (dahinter folgt nur die Einheit), ebenso "Mehl Type 405".
     *
     * @param  list<string>  $woerter
     * @return list<list<string>>
     */
    protected function anZahlenTeilen(array $woerter): array
    {
        $teile = [];
        $aktuell = [];
        $anzahl = count($woerter);

        for ($i = 0; $i < $anzahl; $i++) {
            $wort = $woerter[$i];

            $davor = $aktuell === [] ? '' : Str::lower($aktuell[count($aktuell) - 1]);

            if ($this->istZahl($wort) && $this->enthaeltName($aktuell)
                && ! in_array($davor, self::BINDEWOERTER, true)) {
                $weiter = $i + 1;
                if ($weiter < $anzahl && Units::isKnown($woerter[$weiter])) {
                    $weiter++;
                }

                if ($weiter < $anzahl) {
                    $teile[] = $aktuell;
                    $aktuell = [];
                }
            }

            $aktuell[] = $wort;
        }

        if ($aktuell !== []) {
            $teile[] = $aktuell;
        }

        return $teile;
    }

    /**
     * "Milch Eier Butter" -- so liefert die Spracherkennung manchmal eine
     * Aufzaehlung, ganz ohne Komma. Getrennt wird nur, wenn JEDES Wort fuer
     * sich ein Katalogartikel ist. "Crème fraîche" oder "Brot vom Bäcker"
     * bleiben deshalb ganz.
     *
     * @param  list<string>  $woerter
     * @return list<string>
     */
    protected function anKatalogTeilen(array $woerter, ?Closure $istKatalogartikel): array
    {
        $zeile = trim(implode(' ', $woerter));

        if ($istKatalogartikel === null || count($woerter) < 2) {
            return [$zeile];
        }

        foreach ($woerter as $wort) {
            if ($this->istZahl($wort) || ! $istKatalogartikel($wort)) {
                return [$zeile];
            }
        }

        return $woerter;
    }

    /**
     * Das Pfund kennt die Liste nicht als Einheit -- und sie soll es auch
     * nicht lernen, sonst stehen "1 Pfund Hack" und "500 g Hack" nebeneinander
     * statt addiert.
     */
    protected function pfundInGramm(string $zeile): string
    {
        return preg_replace_callback(
            '/^(\d+(?:,\d+)?)\s+pfund\b/iu',
            fn ($m) => rtrim(rtrim(number_format((float) str_replace(',', '.', $m[1]) * 500, 1, ',', ''), '0'), ',').' g',
            $zeile,
        ) ?? $zeile;
    }

    protected function istZahl(string $wort): bool
    {
        return (bool) preg_match('/^\d+(?:[.,]\d+)?$/', $wort);
    }

    /**
     * @param  list<string>  $woerter
     */
    protected function enthaeltName(array $woerter): bool
    {
        foreach ($woerter as $wort) {
            if (! $this->istZahl($wort) && ! Units::isKnown($wort)) {
                return true;
            }
        }

        return false;
    }
}
