<?php

namespace Tests\Feature\Einkaufsliste;

use App\Modules\Catalog\Models\Product;

/**
 * Mehrere Artikel auf einmal -- gesprochen, diktiert oder getippt.
 *
 * Erst die Vorschau, dann der Mehrfach-Eintrag. Die Spracherkennung selbst
 * läuft im Browser und ist hier nicht zu prüfen; geprüft wird alles, was
 * mit ihrem Ergebnis auf dem Server passiert.
 */
class SpracheingabeTest extends EinkaufslisteTestCase
{
    private function vorschau($user, string $satz, string $ziel = 'liste')
    {
        return $this->actingAs($user)->postJson('/einkaufsliste/sprache/vorschau', [
            'satz' => $satz,
            'ziel' => $ziel,
        ]);
    }

    public function test_die_vorschau_zerlegt_den_satz_und_schreibt_nichts(): void
    {
        [$user] = $this->familie();

        $antwort = $this->vorschau($user, 'Zwei Liter Milch, drei Zwiebeln und Butter')
            ->assertOk()
            ->assertJsonPath('anzahl', 3);

        $html = $antwort->json('html');
        $this->assertStringContainsString('value="2 l"', $html);
        $this->assertStringContainsString('value="Milch"', $html);
        $this->assertStringContainsString('value="3"', $html);
        $this->assertStringContainsString('value="Zwiebeln"', $html);
        $this->assertStringContainsString('Alle 3 auf die Liste', $html);

        $this->assertCount(0, $this->eintraege($user));
    }

    public function test_die_vorschau_zeigt_katalog_und_was_schon_draufsteht(): void
    {
        [$user] = $this->familie();
        $this->imKontext($user, fn () => Product::factory()->create(['name' => 'Milch']));
        $this->aufDieListe($user, '1 l Milch');

        $html = $this->vorschau($user, 'Milch und Quittengelee')->json('html');

        $this->assertStringContainsString('steht drauf · 1 l', $html);
        $this->assertStringContainsString('neu', $html);
    }

    /**
     * "Milch Eier Butter" ohne Komma -- getrennt, weil jedes Wort ein
     * Katalogartikel ist.
     */
    public function test_aufzaehlung_ohne_komma_trennt_mit_dem_katalog(): void
    {
        [$user] = $this->familie();
        $this->imKontext($user, function () {
            Product::factory()->create(['name' => 'Milch']);
            Product::factory()->create(['name' => 'Eier']);
            Product::factory()->create(['name' => 'Butter']);
        });

        $this->vorschau($user, 'Milch Eier Butter')->assertJsonPath('anzahl', 3);
    }

    /**
     * Ohne JavaScript kommt dieselbe Vorschau als eigene Seite.
     */
    public function test_ohne_javascript_kommt_die_vorschau_als_seite(): void
    {
        [$user] = $this->familie();

        $this->actingAs($user)
            ->post('/einkaufsliste/sprache/vorschau', ['satz' => 'Milch und Brot'])
            ->assertOk()
            ->assertSee('Mehrere Artikel prüfen')
            ->assertSee('Alle 2 auf die Liste');
    }

    public function test_ein_leerer_satz_wird_abgewiesen(): void
    {
        [$user] = $this->familie();

        // JSON-Fehler gibt die Anwendung nur unter api/* aus; hier ist es der
        // übliche Weg zurück mit Fehlermeldung. Das Skript schickt ohnehin
        // keinen leeren Satz.
        $this->vorschau($user, '')->assertRedirect()->assertSessionHasErrors('satz');
    }

    public function test_nur_angehakte_zeilen_kommen_auf_die_liste(): void
    {
        [$user] = $this->familie();

        $this->actingAs($user)
            ->post('/einkaufsliste/eintraege/mehrere', [
                'ziel' => 'liste',
                'zeilen' => [
                    ['an' => '1', 'menge' => '2 l', 'text' => 'Milch'],
                    // abgewählt: kein "an"
                    ['menge' => '', 'text' => 'Meer'],
                    ['an' => '1', 'menge' => '0,5 kg', 'text' => 'Mehl'],
                ],
            ])
            ->assertRedirect('/einkaufsliste')
            ->assertSessionHas('status', '2 Artikel stehen auf der Liste: Milch, Mehl.');

        $eintraege = $this->eintraege($user);
        $this->assertSame(['Milch', 'Mehl'], $eintraege->pluck('raw_name')->all());

        $milch = $this->eintrag($user, 'Milch');
        $this->assertEquals(2.0, (float) $milch->amount);
        $this->assertSame('l', $milch->unit);

        $mehl = $this->eintrag($user, 'Mehl');
        $this->assertEquals(0.5, (float) $mehl->amount);
        $this->assertSame('kg', $mehl->unit);
    }

    public function test_gleiche_artikel_werden_addiert(): void
    {
        [$user] = $this->familie();
        $this->aufDieListe($user, '1 l Milch');

        $this->actingAs($user)->post('/einkaufsliste/eintraege/mehrere', [
            'zeilen' => [['an' => '1', 'menge' => '2 l', 'text' => 'Milch']],
        ])->assertSessionHas('status', 'Milch steht auf der Liste.');

        $this->assertCount(1, $this->eintraege($user));
        $this->assertEquals(3.0, (float) $this->eintrag($user, 'Milch')->amount);
    }

    public function test_aus_der_einkaufsansicht_geht_es_dorthin_zurueck(): void
    {
        [$user] = $this->familie();

        $this->actingAs($user)->post('/einkaufsliste/eintraege/mehrere', [
            'ziel' => 'einkaufen',
            'zeilen' => [['an' => '1', 'text' => 'Brot']],
        ])->assertRedirect('/einkaufsliste/einkaufen');

        // Ein fremdes Ziel gibt es nicht -- kein offener Umleiter.
        $this->actingAs($user)->post('/einkaufsliste/eintraege/mehrere', [
            'ziel' => 'https://example.org',
            'zeilen' => [['an' => '1', 'text' => 'Brot']],
        ])->assertSessionHasErrors('ziel');
    }

    public function test_nichts_ausgewaehlt_laesst_die_liste_unveraendert(): void
    {
        [$user] = $this->familie();

        $this->actingAs($user)->post('/einkaufsliste/eintraege/mehrere', [
            'zeilen' => [['text' => 'Milch'], ['an' => '1', 'text' => '  ']],
        ])->assertSessionHas('status', 'Nichts ausgewählt — die Liste ist unverändert.');

        $this->assertDatabaseCount('shopping_list_items', 0);
    }

    public function test_mehr_als_dreissig_zeilen_werden_abgewiesen(): void
    {
        [$user] = $this->familie();

        $zeilen = array_map(fn ($i) => ['an' => '1', 'text' => 'Artikel '.$i], range(1, 31));

        $this->actingAs($user)
            ->post('/einkaufsliste/eintraege/mehrere', ['zeilen' => $zeilen])
            ->assertSessionHasErrors('zeilen');

        $this->assertDatabaseCount('shopping_list_items', 0);
    }

    /**
     * Die Vorschau kennt nur den Katalog der eigenen Familie.
     */
    public function test_die_vorschau_sieht_keinen_fremden_katalog(): void
    {
        [$eigen] = $this->familie();
        [$fremd] = $this->familie('fremd@example.test', 'Familie Fremd');
        $this->imKontext($fremd, fn () => Product::factory()->create(['name' => 'Kaviar']));

        $html = $this->vorschau($eigen, 'Kaviar')->json('html');

        $this->assertStringNotContainsString('aus dem Katalog', $html);
        $this->assertStringContainsString('neu', $html);
    }

    public function test_ohne_anmeldung_geht_nichts(): void
    {
        $this->post('/einkaufsliste/sprache/vorschau', ['satz' => 'Milch'])->assertRedirect('/login');
        $this->post('/einkaufsliste/eintraege/mehrere', ['zeilen' => [['an' => '1', 'text' => 'Milch']]])
            ->assertRedirect('/login');
    }

    public function test_die_seiten_tragen_den_sprachknopf(): void
    {
        [$user] = $this->familie();

        $this->actingAs($user)->get('/einkaufsliste')
            ->assertOk()
            ->assertSee('data-sprache-knopf', false)
            ->assertSee('Mehrere auf einmal');

        $this->actingAs($user)->get('/einkaufsliste/einkaufen')
            ->assertOk()
            ->assertSee('data-sprache-knopf', false)
            ->assertSee('sprach-blatt', false);
    }
}
