<?php

namespace Tests\Unit;

use App\Modules\ShoppingList\Services\ListCommandMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Einkaufslisten-Aufträge in Alexa-Sätzen erkennen.
 *
 * Die Sätze sind so geschrieben, wie Alexa Media Player sie liefert: klein,
 * ohne Satzzeichen.
 */
class ListCommandMatcherTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: ?string}>
     */
    public static function saetze(): array
    {
        return [
            'setze … auf die einkaufsliste' => ['setze milch und eier auf die einkaufsliste', 'milch und eier'],
            'setz … auf meine einkaufsliste' => ['setz zwei liter milch auf meine einkaufsliste', 'zwei liter milch'],
            'schreib … auf die liste' => ['schreib butter auf die liste', 'butter'],
            'füge … zur einkaufsliste hinzu' => ['füge kaffee zur einkaufsliste hinzu', 'kaffee'],
            'füge … zu meiner einkaufsliste hinzu' => ['füge äpfel zu meiner einkaufsliste hinzu', 'äpfel'],
            'pack … auf die einkaufsliste' => ['pack nudeln auf die einkaufsliste', 'nudeln'],
            'ohne verb' => ['milch auf die einkaufsliste', 'milch'],
            'ohne verb mit setzen' => ['brot auf die einkaufsliste setzen', 'brot'],
            'liste zuerst' => ['einkaufsliste zucker', 'zucker'],
            'mit alexa davor' => ['alexa setze mehl auf die einkaufsliste', 'mehl'],
            'mit bitte' => ['bitte setze salz auf die einkaufsliste', 'salz'],
            'groß geschrieben' => ['Setze Milch auf die Einkaufsliste.', 'milch'],
            'einkaufs liste getrennt' => ['setze tee auf die einkaufs liste', 'tee'],
            'frage' => ['was steht auf der einkaufsliste', null],
            'vorlesen' => ['lies meine einkaufsliste vor', null],
            'liste vorlesen' => ['einkaufsliste vorlesen', null],
            'löschen' => ['lösche milch von der einkaufsliste', null],
            'entfernen' => ['entferne milch von meiner einkaufsliste', null],
            'nimm von der liste' => ['nimm milch von der einkaufsliste', null],
            'ohne liste' => ['schalte das licht an', null],
            'andere liste' => ['setze zahnarzt auf die to do liste', null],
            'leer' => ['', null],
        ];
    }

    #[DataProvider('saetze')]
    public function test_saetze(string $satz, ?string $erwartet): void
    {
        $this->assertSame($erwartet, (new ListCommandMatcher)->match($satz));
    }
}
