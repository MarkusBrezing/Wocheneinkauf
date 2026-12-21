<?php

namespace Tests\Unit;

use App\Modules\ShoppingList\Services\SpokenListSplitter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Gesprochene Sätze in Eingabezeilen zerlegen.
 *
 * Die Beispiele sind so geschrieben, wie die Spracherkennung von Chrome und
 * Safari sie tatsächlich liefert: Substantive groß, Zahlen mal als Wort, mal
 * als Ziffer, Satzzeichen mal da, mal nicht.
 */
class SpokenListSplitterTest extends TestCase
{
    private function zerlege(string $satz, ?array $katalog = null): array
    {
        $istArtikel = $katalog === null
            ? null
            : fn (string $wort) => in_array(mb_strtolower($wort), $katalog, true);

        return (new SpokenListSplitter)->split($satz, $istArtikel);
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function saetze(): array
    {
        return [
            'Komma und "und"' => ['Zwei Liter Milch, drei Zwiebeln und Butter', ['2 Liter Milch', '3 Zwiebeln', 'Butter']],
            'ein einzelner Artikel' => ['Milch', ['Milch']],
            'Dezimalkomma bleibt' => ['1,5 Liter Milch und Brot', ['1,5 Liter Milch', 'Brot']],
            'Füllwörter vorn' => ['Wir brauchen noch Milch', ['Milch']],
            'Füllwörter hinten' => ['Schreib Brot auf die Liste', ['Brot']],
            'Bitte am Ende' => ['Eier bitte', ['Eier']],
            'Artikel vor dem Namen' => ['Die Sahne und den Käse', ['Sahne', 'Käse']],
            'halbes Kilo' => ['ein halbes Kilo Mehl', ['0,5 Kilo Mehl']],
            'eineinhalb' => ['eineinhalb Liter Apfelsaft', ['1,5 Liter Apfelsaft']],
            'ein paar' => ['ein paar Äpfel', ['2 Äpfel']],
            'ein bisschen fällt weg' => ['ein bisschen Petersilie', ['Petersilie']],
            'eine am Anfang ist eins' => ['eine Gurke', ['1 Gurke']],
            'eine mittendrin nicht' => ['Brot für eine Woche', ['Brot für eine Woche']],
            'zusammengesetzte Zahl' => ['fünfhundert Gramm Hackfleisch', ['500 Gramm Hackfleisch']],
            'zweiundzwanzig' => ['zweiundzwanzig Teelichter', ['22 Teelichter']],
            'Pfund wird Gramm' => ['ein Pfund Hack', ['500 g Hack']],
            'Menge hinten bleibt dran' => ['Milch zwei Liter', ['Milch 2 Liter']],
            'ohne Satzzeichen, an Zahlen getrennt' => ['2 Liter Milch 3 Zwiebeln', ['2 Liter Milch', '3 Zwiebeln']],
            'Typ-Nummer trennt nicht' => ['Mehl Type 405', ['Mehl Type 405']],
            '"und" im Wort trennt nicht' => ['Mundwasser und Seife', ['Mundwasser', 'Seife']],
            'Punkt am Ende' => ['Milch und Brot.', ['Milch', 'Brot']],
            'nur Füllwörter' => ['bitte noch', []],
            'leer' => ['   ', []],
        ];
    }

    #[DataProvider('saetze')]
    public function test_saetze_werden_in_zeilen_zerlegt(string $satz, array $erwartet): void
    {
        $this->assertSame($erwartet, $this->zerlege($satz));
    }

    /**
     * Ohne Satzzeichen liefert die Erkennung manchmal "Milch Eier Butter".
     * Getrennt wird nur, wenn jedes Wort für sich ein Katalogartikel ist.
     */
    public function test_aufzaehlung_ohne_komma_wird_nur_mit_katalog_getrennt(): void
    {
        $katalog = ['milch', 'eier', 'butter'];

        $this->assertSame(['Milch', 'Eier', 'Butter'], $this->zerlege('Milch Eier Butter', $katalog));
        $this->assertSame(['Milch Eier Butter'], $this->zerlege('Milch Eier Butter'));

        // Ein unbekanntes Wort -- die Zeile bleibt ganz.
        $this->assertSame(['Brot vom Bäcker'], $this->zerlege('Brot vom Bäcker', ['brot']));
    }

    public function test_mehr_als_dreissig_zeilen_werden_abgeschnitten(): void
    {
        $satz = implode(', ', array_map(fn ($i) => 'Artikel'.$i, range(1, 40)));

        $this->assertCount(SpokenListSplitter::HOECHSTENS, $this->zerlege($satz));
    }

    public function test_zahlwoerter(): void
    {
        $splitter = new SpokenListSplitter;

        $this->assertSame(1, $splitter->zahlwort('eins'));
        $this->assertSame(12, $splitter->zahlwort('zwölf'));
        $this->assertSame(99, $splitter->zahlwort('neunundneunzig'));
        $this->assertSame(250, $splitter->zahlwort('zweihundertfünfzig'));
        $this->assertSame(1500, $splitter->zahlwort('tausendfünfhundert'));
        $this->assertNull($splitter->zahlwort('Hundertwasser'));
        $this->assertNull($splitter->zahlwort('Milch'));
    }
}
