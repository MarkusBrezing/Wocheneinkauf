<?php

namespace Tests\Feature;

use App\Core\Models\Family;
use App\Core\Models\User;
use App\Core\Services\FamilyProvisioner;
use App\Core\Services\InvitationService;
use App\Core\Services\ProvisionalAccountPurger;
use App\Core\Services\RegistrationGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Die Registrierung gegen Bots (A-01): geschlossen nur mit Einladung,
 * Honigtopf, Mindestzeit, Mengenbremse -- und das Aufräumen vorläufiger
 * Konten, die nie bestätigt wurden.
 */
class RegistrierungsschutzTest extends TestCase
{
    use RefreshDatabase;

    // ---------------------------------------------------------------- Hürden

    public function test_ein_ausgefuellter_honigtopf_verhindert_das_konto(): void
    {
        $this->registrieren('bot@example.test', [RegistrationGuard::HONEYPOT => 'https://spam.example'])
            ->assertSessionHasErrors('registrierung');

        $this->assertDatabaseMissing('users', ['email' => 'bot@example.test']);
        $this->assertSame(0, Family::count());
    }

    public function test_ohne_zeitstempel_entsteht_kein_konto(): void
    {
        $this->post('/register', [
            'name' => 'Bot',
            'email' => 'bot@example.test',
            'password' => 'ein-sicheres-passwort',
            'password_confirmation' => 'ein-sicheres-passwort',
        ])->assertSessionHasErrors('registrierung');

        $this->assertDatabaseMissing('users', ['email' => 'bot@example.test']);
    }

    public function test_zu_schnell_abgeschickt_entsteht_kein_konto(): void
    {
        $this->registrieren('bot@example.test', $this->registrierungsschutz(vorSekunden: 1))
            ->assertSessionHasErrors('registrierung');

        $this->assertDatabaseMissing('users', ['email' => 'bot@example.test']);
    }

    /**
     * Der Zeitstempel ist verschlüsselt. Ein Bot, der einfach eine alte Zahl
     * hineinschreibt, kommt nicht durch.
     */
    public function test_ein_gefaelschter_zeitstempel_hilft_nicht(): void
    {
        $this->registrieren('bot@example.test', [
            RegistrationGuard::HONEYPOT => '',
            RegistrationGuard::TIMESTAMP => (string) (now()->getTimestamp() - 60),
        ])->assertSessionHasErrors('registrierung');

        $this->assertDatabaseMissing('users', ['email' => 'bot@example.test']);
    }

    public function test_das_formular_bringt_honigtopf_und_zeitstempel_mit(): void
    {
        $html = $this->get('/register')->assertOk()->getContent();

        $this->assertStringContainsString('name="'.RegistrationGuard::HONEYPOT.'"', $html);
        $this->assertMatchesRegularExpression('/name="'.RegistrationGuard::TIMESTAMP.'" value="([^"]+)"/', $html);

        preg_match('/name="'.RegistrationGuard::TIMESTAMP.'" value="([^"]+)"/', $html, $treffer);
        $this->assertEqualsWithDelta(now()->getTimestamp(), (int) Crypt::decryptString(html_entity_decode($treffer[1])), 5);
    }

    public function test_mehr_als_drei_konten_je_stunde_und_adresse_werden_gebremst(): void
    {
        foreach (['a', 'b', 'c'] as $name) {
            $this->registrieren($name.'@example.test')->assertSessionHasNoErrors();
            auth()->logout();
        }

        $this->registrieren('d@example.test')->assertSessionHasErrors('registrierung');
        $this->assertDatabaseMissing('users', ['email' => 'd@example.test']);

        // Von einer anderen Verbindung geht es weiter.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->registrieren('e@example.test')
            ->assertSessionHasNoErrors();
    }

    /** Wer sich beim Passwort vertippt, verbraucht nichts von der Bremse. */
    public function test_fehlversuche_zaehlen_nicht_gegen_die_bremse(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/register', [
                'name' => 'Vertippt',
                'email' => 'vertippt@example.test',
                'password' => 'ein-sicheres-passwort',
                'password_confirmation' => 'ein-anderes-passwort',
            ] + $this->registrierungsschutz())->assertSessionHasErrors('password');
        }

        $this->registrieren('vertippt@example.test')->assertSessionHasNoErrors();
    }

    // --------------------------------------------------- Geschlossene Registrierung

    public function test_geschlossen_zeigt_register_einen_hinweis_statt_des_formulars(): void
    {
        config(['registrierung.offen' => false]);

        $this->get('/register')
            ->assertOk()
            ->assertSee('nur mit Einladung')
            ->assertDontSee('name="password"', false);
    }

    public function test_geschlossen_entsteht_ohne_einladung_kein_konto(): void
    {
        config(['registrierung.offen' => false]);

        $this->registrieren('fremd@example.test')->assertSessionHasErrors('registrierung');

        $this->assertDatabaseMissing('users', ['email' => 'fremd@example.test']);
        $this->assertSame(0, Family::count());
    }

    /** Eine erfundene Einladung öffnet die geschlossene Registrierung nicht. */
    public function test_geschlossen_hilft_eine_erfundene_einladung_nicht(): void
    {
        config(['registrierung.offen' => false]);

        $this->registrieren('fremd@example.test', ['einladung' => 'erfunden'] + $this->registrierungsschutz())
            ->assertSessionHasErrors('einladung');

        $this->assertDatabaseMissing('users', ['email' => 'fremd@example.test']);
    }

    public function test_geschlossen_bleibt_der_weg_ueber_eine_einladung_offen(): void
    {
        config(['registrierung.offen' => false]);

        $owner = User::factory()->create();
        $familie = app(FamilyProvisioner::class)->createFor($owner, 'Familie Test');
        ['token' => $token] = app(InvitationService::class)->create($familie, $owner, 'oma@example.test');

        // Der Link aus der Einladungsmail zeigt das Formular.
        $this->get('/einladung/'.$token)->assertOk()->assertSee('name="password"', false);

        $this->registrieren('oma@example.test', ['einladung' => $token] + $this->registrierungsschutz())
            ->assertSessionHasNoErrors();

        $oma = User::where('email', 'oma@example.test')->firstOrFail();
        $this->assertSame('member', $oma->roleIn($familie));
    }

    public function test_geschlossen_verschwindet_der_knopf_konto_anlegen(): void
    {
        $this->get('/')->assertSee('Konto anlegen');
        $this->get('/login')->assertSee('Neues Konto anlegen');

        config(['registrierung.offen' => false]);

        $this->get('/')->assertDontSee('Konto anlegen');
        $this->get('/login')->assertDontSee('Neues Konto anlegen');
    }

    // ------------------------------------------------------ Vorläufige Konten

    public function test_ein_neues_konto_ist_vorlaeufig_bis_zur_bestaetigung(): void
    {
        $this->registrieren('neu@example.test')->assertSessionHasNoErrors();

        $neu = User::where('email', 'neu@example.test')->firstOrFail();
        $this->assertTrue($neu->is_provisional);

        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $neu->getKey(),
            'hash' => sha1($neu->getEmailForVerification()),
        ]);

        $this->actingAs($neu)->get($link)->assertRedirect();

        $neu->refresh();
        $this->assertNotNull($neu->email_verified_at);
        $this->assertFalse($neu->is_provisional);
    }

    public function test_nach_einer_woche_unbestaetigt_verschwinden_konto_und_familie(): void
    {
        $bot = $this->vorlaeufigesKonto('bot@example.test', vorTagen: 8);
        $familie = $bot->currentFamily;

        // Die Familie hat ihre Startdaten bekommen -- genau die sind der Müll.
        $this->assertGreaterThan(0, DB::table('product_groups')->where('family_id', $familie->getKey())->count());

        $this->assertSame(1, app(ProvisionalAccountPurger::class)->purge());

        $this->assertDatabaseMissing('users', ['id' => $bot->getKey()]);
        $this->assertDatabaseMissing('families', ['id' => $familie->getKey()]);
        $this->assertSame(0, DB::table('product_groups')->where('family_id', $familie->getKey())->count());
    }

    public function test_innerhalb_der_woche_bleibt_ein_vorlaeufiges_konto(): void
    {
        $neu = $this->vorlaeufigesKonto('neu@example.test', vorTagen: 3);

        $this->assertSame(0, app(ProvisionalAccountPurger::class)->purge());
        $this->assertDatabaseHas('users', ['id' => $neu->getKey()]);
    }

    /**
     * Wer seine Adresse ändert, verliert die Bestätigung, bis er die neue
     * bestätigt. Ein solches Konto ist echt und bleibt -- deshalb die eigene
     * Markierung statt "email_verified_at IS NULL".
     */
    public function test_ein_echtes_konto_mit_geaenderter_adresse_bleibt(): void
    {
        $echt = User::factory()->create(['email_verified_at' => null, 'created_at' => now()->subYear()]);
        $familie = app(FamilyProvisioner::class)->createFor($echt);

        $this->assertSame(0, app(ProvisionalAccountPurger::class)->purge());

        $this->assertDatabaseHas('users', ['id' => $echt->getKey()]);
        $this->assertDatabaseHas('families', ['id' => $familie->getKey()]);
    }

    /** Wer über eine Einladung kam, hinterlässt eine echte Familie -- die bleibt. */
    public function test_ein_eingeladenes_vorlaeufiges_konto_nimmt_die_familie_nicht_mit(): void
    {
        $owner = User::factory()->create();
        $familie = app(FamilyProvisioner::class)->createFor($owner, 'Familie Test');

        $gast = User::factory()->create(['email_verified_at' => null, 'created_at' => now()->subDays(8)]);
        $gast->forceFill(['is_provisional' => true])->save();
        app(FamilyProvisioner::class)->join($gast, $familie, 'member');

        $this->assertSame(1, app(ProvisionalAccountPurger::class)->purge());

        $this->assertDatabaseMissing('users', ['id' => $gast->getKey()]);
        $this->assertDatabaseHas('families', ['id' => $familie->getKey()]);
        $this->assertSame('owner', $owner->refresh()->roleIn($familie));
    }

    /** Aufgeräumt wird bei der Anmeldung -- es gibt keinen Cron. */
    public function test_eine_anmeldung_stoesst_das_aufraeumen_an(): void
    {
        $bot = $this->vorlaeufigesKonto('bot@example.test', vorTagen: 8);
        $echt = User::factory()->create(['email' => 'echt@example.test']);

        $this->post('/login', ['email' => 'echt@example.test', 'password' => 'password'])->assertRedirect();

        $this->assertDatabaseMissing('users', ['id' => $bot->getKey()]);
        $this->assertDatabaseHas('users', ['id' => $echt->getKey()]);
    }

    /** ... und bei jeder Registrierung. */
    public function test_eine_registrierung_stoesst_das_aufraeumen_an(): void
    {
        $bot = $this->vorlaeufigesKonto('bot@example.test', vorTagen: 8);

        $this->registrieren('neu@example.test')->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('users', ['id' => $bot->getKey()]);
        $this->assertDatabaseHas('users', ['email' => 'neu@example.test']);
    }

    // --------------------------------------------------------------- Helfer

    /**
     * @param  array<string, string>|null  $schutz
     */
    protected function registrieren(string $email, ?array $schutz = null): TestResponse
    {
        return $this->post('/register', [
            'name' => 'Neu',
            'email' => $email,
            'password' => 'ein-sicheres-passwort',
            'password_confirmation' => 'ein-sicheres-passwort',
        ] + ($schutz ?? $this->registrierungsschutz()));
    }

    /** Ein Konto, wie es ein Bot hinterlässt: registriert, nie bestätigt. */
    protected function vorlaeufigesKonto(string $email, int $vorTagen): User
    {
        $konto = User::factory()->create([
            'email' => $email,
            'email_verified_at' => null,
            'created_at' => now()->subDays($vorTagen),
        ]);
        $konto->forceFill(['is_provisional' => true])->save();
        app(FamilyProvisioner::class)->createFor($konto);

        return $konto->refresh();
    }
}
