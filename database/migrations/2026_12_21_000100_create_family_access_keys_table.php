<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Zugangsschlüssel je Familie -- für Dienste ohne Anmeldung, zuerst Home
 * Assistant, das gesprochene Alexa-Sätze an /api/zuruf weiterreicht.
 *
 * Gespeichert wird nur der SHA-256 des Schlüssels, wie beim Einladungslink:
 * Wer die Datenbank liest, kann damit nichts eintragen.
 *
 * user_id ist der Nutzer, in dessen Namen eingetragen wird. Der Fremdschlüssel
 * zeigt im Verbund auf die Mitgliedschaft (family_user), nicht auf users
 * allein (R-03): Verlässt jemand die Familie, verschwinden seine Schlüssel
 * mit -- ein Schlüssel kann nie für eine Familie schreiben, zu der sein
 * Nutzer nicht mehr gehört.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_access_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->string('name', 60);
            $table->char('key_hash', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $table->timestamp('last_used_at')->nullable();
            // Zuletzt verarbeitete Kennung des Absenders -- fängt eine
            // Meldung ab, die Home Assistant nach einem Neustart wiederholt.
            $table->string('last_kennung', 40)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign(['family_id', 'user_id'])
                ->references(['family_id', 'user_id'])->on('family_user')->cascadeOnDelete();
        });

        // Einträge, die per Zuruf (Alexa über Home Assistant) kamen, sollen
        // auf der Liste als solche erkennbar sein.
        $this->quelle("'manual','recipe','pantry','standing','mealplan','template','voice'");
    }

    public function down(): void
    {
        DB::table('shopping_list_items')->where('source', 'voice')->update(['source' => 'manual']);

        $this->quelle("'manual','recipe','pantry','standing','mealplan','template'");

        Schema::dropIfExists('family_access_keys');
    }

    protected function quelle(string $werte): void
    {
        DB::statement(
            "ALTER TABLE shopping_list_items MODIFY source ENUM({$werte}) NOT NULL DEFAULT 'manual'"
        );
    }
};
