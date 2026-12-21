<?php

namespace Tests\Feature\Einkaufsliste;

use App\Core\Models\Family;
use App\Core\Models\FamilyAccessKey;
use App\Core\Models\User;
use App\Modules\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Zuruf: Home Assistant reicht einen Alexa-Satz an /api/zuruf weiter.
 */
class ZurufTest extends EinkaufslisteTestCase
{
    private function schluessel(User $user, Family $family): string
    {
        return FamilyAccessKey::erzeugen($family, $user, 'Home Assistant')['klartext'];
    }

    private function zuruf(?string $schluessel, string $text, ?string $kennung = null)
    {
        $kopf = $schluessel === null ? [] : ['Authorization' => 'Bearer '.$schluessel];

        return $this->withHeaders($kopf)->postJson('/api/zuruf', array_filter([
            'text' => $text,
            'kennung' => $kennung,
            'geraet' => 'Schlafzimmer',
        ]));
    }

    public function test_ein_zuruf_setzt_die_artikel_auf_die_liste(): void
    {
        [$user, $family] = $this->familie();
        $schluessel = $this->schluessel($user, $family);

        $this->zuruf($schluessel, 'setze zwei liter milch und eier auf die einkaufsliste')
            ->assertOk()
            ->assertJson(['erkannt' => true, 'eingetragen' => ['Milch', 'Eier']]);

        $milch = $this->eintrag($user, 'Milch');
        $this->assertEquals(2.0, (float) $milch->amount);
        $this->assertSame('l', $milch->unit);
        $this->assertSame('voice', $milch->source);

        $this->assertDatabaseHas('activity_log', ['action' => 'list.zuruf', 'user_id' => $user->getKey()]);
    }

    /**
     * Ohne Satzzeichen trennt der Katalog -- und gibt die Schreibweise vor.
     */
    public function test_katalog_trennt_und_gibt_die_schreibweise_vor(): void
    {
        [$user, $family] = $this->familie();
        $this->imKontext($user, function () {
            Product::factory()->create(['name' => 'Butter']);
            Product::factory()->create(['name' => 'Kaffee']);
        });

        $this->zuruf($this->schluessel($user, $family), 'setze butter kaffee auf die einkaufsliste')
            ->assertJson(['eingetragen' => ['Butter', 'Kaffee']]);
    }

    public function test_unbekanntes_beginnt_gross(): void
    {
        [$user, $family] = $this->familie();

        $this->zuruf($this->schluessel($user, $family), 'setze äpfel auf die einkaufsliste')
            ->assertJson(['eingetragen' => ['Äpfel']]);
    }

    public function test_gleiche_artikel_werden_addiert(): void
    {
        [$user, $family] = $this->familie();
        $this->aufDieListe($user, '1 l Milch');

        $this->zuruf($this->schluessel($user, $family), 'setze zwei liter milch auf die einkaufsliste')->assertOk();

        $this->assertCount(1, $this->eintraege($user));
        $this->assertEquals(3.0, (float) $this->eintrag($user, 'Milch')->amount);
    }

    public function test_dieselbe_kennung_traegt_nur_einmal_ein(): void
    {
        [$user, $family] = $this->familie();
        $schluessel = $this->schluessel($user, $family);

        $this->zuruf($schluessel, 'setze brot auf die einkaufsliste', '1797849387900')->assertJson(['eingetragen' => ['Brot']]);
        $this->zuruf($schluessel, 'setze brot auf die einkaufsliste', '1797849387900')->assertJson(['doppelt' => true]);

        $this->assertCount(1, $this->eintraege($user));
        $this->assertNull($this->eintrag($user, 'Brot')->amount);
    }

    /**
     * Home Assistant schickt den Zeitstempel als JSON-Zahl, auch wenn die
     * Automation "| string" sagt. Das darf den Zuruf nicht kosten (1.4.1).
     */
    public function test_eine_kennung_als_zahl_wird_als_text_uebernommen(): void
    {
        [$user, $family] = $this->familie();
        $schluessel = $this->schluessel($user, $family);
        $senden = fn () => $this->withHeaders(['Authorization' => 'Bearer '.$schluessel])
            ->postJson('/api/zuruf', ['text' => 'setze kreuzkümmel auf die einkaufsliste', 'kennung' => 1797851579570, 'geraet' => 'Polk']);

        $senden()->assertOk()->assertJson(['eingetragen' => ['Kreuzkümmel']]);
        $senden()->assertOk()->assertJson(['doppelt' => true]);

        $this->assertCount(1, $this->eintraege($user));
        $this->assertSame('1797851579570', FamilyAccessKey::query()->sole()->last_kennung);
    }

    public function test_ein_satz_ohne_auftrag_schreibt_nichts(): void
    {
        [$user, $family] = $this->familie();

        $this->zuruf($this->schluessel($user, $family), 'was steht auf der einkaufsliste')
            ->assertOk()
            ->assertJson(['erkannt' => false, 'eingetragen' => []]);

        $this->assertDatabaseCount('shopping_list_items', 0);
    }

    public function test_ohne_falschem_oder_widerrufenem_schluessel_401(): void
    {
        [$user, $family] = $this->familie();
        $schluessel = $this->schluessel($user, $family);

        $this->zuruf(null, 'setze milch auf die einkaufsliste')->assertUnauthorized();
        $this->zuruf('falsch', 'setze milch auf die einkaufsliste')->assertUnauthorized();

        FamilyAccessKey::query()->update(['revoked_at' => now()]);
        $this->zuruf($schluessel, 'setze milch auf die einkaufsliste')->assertUnauthorized();

        $this->assertDatabaseCount('shopping_list_items', 0);
    }

    /**
     * Der Schlüssel einer Familie schreibt nur auf deren Liste.
     */
    public function test_der_schluessel_schreibt_nur_in_die_eigene_familie(): void
    {
        [$eigen, $eigeneFamilie] = $this->familie();
        [$fremd] = $this->familie('fremd@example.test', 'Familie Fremd');
        $this->imKontext($fremd, fn () => Product::factory()->create(['name' => 'Kaviar']));

        $this->zuruf($this->schluessel($eigen, $eigeneFamilie), 'setze kaviar auf die einkaufsliste')
            ->assertJson(['eingetragen' => ['Kaviar']]);

        $kaviar = $this->eintrag($eigen, 'Kaviar');
        $this->assertSame($eigeneFamilie->getKey(), $kaviar->family_id);
        $this->assertNull($kaviar->product_id, 'Der Katalog der fremden Familie ist tabu.');
        $this->assertSame(0, DB::table('shopping_list_items')->where('family_id', '!=', $eigeneFamilie->getKey())->count());
    }

    public function test_wer_die_familie_verlaesst_nimmt_seine_schluessel_mit(): void
    {
        [$owner, $family] = $this->familie();
        $admin = $this->mitglied($family, 'admin@example.test', 'admin');
        $schluessel = $this->schluessel($admin, $family);

        $this->actingAs($owner)->delete('/familie/mitglieder/'.$admin->public_id)->assertRedirect();

        $this->assertDatabaseCount('family_access_keys', 0);
        $this->zuruf($schluessel, 'setze milch auf die einkaufsliste')->assertUnauthorized();
    }

    public function test_zu_viele_zurufe_werden_gebremst(): void
    {
        [$user, $family] = $this->familie();
        $schluessel = $this->schluessel($user, $family);

        for ($i = 0; $i < 20; $i++) {
            $this->zuruf($schluessel, 'wie spät ist es auf der liste')->assertOk();
        }

        $this->zuruf($schluessel, 'setze milch auf die einkaufsliste')->assertStatus(429);
    }

    public function test_fehlversuche_werden_gebremst(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->zuruf('falsch'.$i, 'setze milch auf die einkaufsliste')->assertUnauthorized();
        }

        $this->zuruf('falsch', 'setze milch auf die einkaufsliste')->assertStatus(429);
    }

    public function test_ein_zu_langer_text_wird_abgewiesen(): void
    {
        [$user, $family] = $this->familie();

        $this->zuruf($this->schluessel($user, $family), str_repeat('milch ', 100).'auf die einkaufsliste')
            ->assertStatus(422);
    }

    public function test_die_liste_zeigt_was_per_alexa_kam(): void
    {
        [$user, $family] = $this->familie();
        $this->zuruf($this->schluessel($user, $family), 'setze milch auf die einkaufsliste');

        $this->actingAs($user)->get('/einkaufsliste')->assertSee('· Alexa');
    }

    // --- Verwaltung auf der Familienseite ---------------------------------

    public function test_der_schluessel_erscheint_genau_einmal_und_liegt_nur_als_hash_vor(): void
    {
        [$user] = $this->familie();

        $this->actingAs($user)->post('/familie/schluessel', ['name' => 'Home Assistant'])
            ->assertRedirect()
            ->assertSessionHas('neuer_schluessel');

        $klartext = session('neuer_schluessel');
        $key = FamilyAccessKey::sole();

        $this->assertSame(48, strlen($klartext));
        $this->assertSame(hash('sha256', $klartext), $key->key_hash);
        $this->assertDatabaseMissing('family_access_keys', ['key_hash' => $klartext]);
        $this->assertDatabaseHas('activity_log', ['action' => 'access_key.created']);

        // Die Seite nach der Weiterleitung zeigt ihn, jede weitere nicht mehr.
        $this->actingAs($user)->get('/familie')->assertOk()->assertSee($klartext);
        $this->actingAs($user)->get('/familie')->assertOk()->assertDontSee($klartext);
    }

    public function test_nur_owner_und_admin_verwalten_schluessel(): void
    {
        [$owner, $family] = $this->familie();
        $kind = $this->mitglied($family, 'kind@example.test', 'child');
        $mitglied = $this->mitglied($family, 'mitglied@example.test', 'member');

        $this->actingAs($kind)->post('/familie/schluessel', ['name' => 'x'])->assertForbidden();
        $this->actingAs($mitglied)->post('/familie/schluessel', ['name' => 'x'])->assertForbidden();

        $id = FamilyAccessKey::erzeugen($family, $owner, 'Home Assistant')['key']->getKey();
        $this->actingAs($mitglied)->delete('/familie/schluessel/'.$id)->assertForbidden();

        $this->assertDatabaseCount('family_access_keys', 1);
    }

    public function test_widerrufen(): void
    {
        [$owner, $family] = $this->familie();
        ['key' => $key, 'klartext' => $klartext] = FamilyAccessKey::erzeugen($family, $owner, 'Home Assistant');

        $this->actingAs($owner)->delete('/familie/schluessel/'.$key->getKey())->assertRedirect();

        $this->assertNotNull($key->refresh()->revoked_at);
        $this->assertDatabaseHas('activity_log', ['action' => 'access_key.revoked']);
        $this->zuruf($klartext, 'setze milch auf die einkaufsliste')->assertUnauthorized();
    }

    public function test_ein_fremder_schluessel_laesst_sich_nicht_widerrufen(): void
    {
        [$eigen] = $this->familie();
        [$fremd, $fremdeFamilie] = $this->familie('fremd@example.test', 'Familie Fremd');
        $key = FamilyAccessKey::erzeugen($fremdeFamilie, $fremd, 'Home Assistant')['key'];

        $this->actingAs($eigen)->delete('/familie/schluessel/'.$key->getKey())->assertNotFound();

        $this->assertNull($key->refresh()->revoked_at);
    }
}
