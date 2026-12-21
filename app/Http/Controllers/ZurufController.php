<?php

namespace App\Http\Controllers;

use App\Core\Models\ActivityLog;
use App\Core\Models\FamilyAccessKey;
use App\Core\Support\FamilyContext;
use App\Modules\Catalog\Models\Product;
use App\Modules\ShoppingList\Data\ParsedItem;
use App\Modules\ShoppingList\Services\ItemTextParser;
use App\Modules\ShoppingList\Services\ListCommandMatcher;
use App\Modules\ShoppingList\Services\ShoppingListManager;
use App\Modules\ShoppingList\Services\SpokenListSplitter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Zuruf: Ein gesprochener Satz, den Home Assistant von einem Echo mitgelesen
 * hat, landet auf der Einkaufsliste -- "setze milch und eier auf die
 * einkaufsliste".
 *
 * Anders als die Spracheingabe im Browser ohne Vorschau: Es gibt niemanden,
 * der sie ansehen würde. Erkennungsfehler landen deshalb auf der Liste, und
 * zwar sichtbar als "per Alexa" -- lieber "Meer" auf der Liste als still
 * verworfen.
 *
 * Kein Sitzungscookie, kein CSRF: Der Absender weist sich mit einem
 * Zugangsschlüssel der Familie aus (Authorization: Bearer …). Der Schlüssel
 * kann nur eintragen -- lesen und löschen gehen damit nicht.
 *
 * Liegt unter api/, damit Fehler als JSON zurückkommen (bootstrap/app.php).
 */
class ZurufController extends Controller
{
    /** Zurufe je Schlüssel und Minute. Ein Haushalt spricht nicht schneller. */
    protected const JE_MINUTE = 20;

    /** Fehlversuche je Adresse und Minute, bevor sie gebremst wird. */
    protected const FEHLVERSUCHE = 10;

    public function __invoke(
        Request $request,
        FamilyContext $kontext,
        ListCommandMatcher $matcher,
        SpokenListSplitter $splitter,
        ItemTextParser $parser,
        ShoppingListManager $manager,
    ): JsonResponse {
        $ipSchluessel = 'zuruf-ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($ipSchluessel, self::FEHLVERSUCHE)) {
            return response()->json(['fehler' => 'Zu viele Versuche.'], 429);
        }

        $key = FamilyAccessKey::finde($request->bearerToken());

        if ($key === null) {
            // Immer dieselbe Antwort: kein Hinweis, ob es den Schlüssel gab
            // oder ob er widerrufen wurde.
            RateLimiter::hit($ipSchluessel, 60);

            return response()->json(['fehler' => 'Nicht berechtigt.'], 401);
        }

        $keySchluessel = 'zuruf-key:'.$key->getKey();
        if (RateLimiter::tooManyAttempts($keySchluessel, self::JE_MINUTE)) {
            return response()->json(['fehler' => 'Zu viele Zurufe.'], 429);
        }
        RateLimiter::hit($keySchluessel, 60);

        // Home Assistant macht aus einem gerenderten Template wieder einen
        // nativen Typ: Alexas Zeitstempel kommt als JSON-Zahl, auch mit
        // "| string" in der Automation. Eine Zahl ist hier keine falsche
        // Eingabe, sondern dieselbe Kennung -- also als Text übernehmen,
        // statt den Zuruf mit 422 zu verlieren (so geschehen beim ersten
        // echten Zuruf, 1.4.1).
        foreach (['kennung', 'geraet'] as $feld) {
            $wert = $request->input($feld);
            if (is_int($wert) || (is_float($wert) && floor($wert) === $wert)) {
                $request->merge([$feld => sprintf('%.0f', $wert)]);
            }
        }

        $daten = $request->validate([
            'text' => ['required', 'string', 'max:500'],
            'kennung' => ['nullable', 'string', 'max:40'],
            'geraet' => ['nullable', 'string', 'max:60'],
        ]);

        $artikel = $matcher->match($daten['text']);

        if ($artikel === null) {
            $key->forceFill(['last_used_at' => now()])->save();

            return response()->json(['erkannt' => false, 'eingetragen' => []]);
        }

        return $kontext->runFor($key->family_id, fn () => DB::transaction(function () use (
            $key, $daten, $artikel, $splitter, $parser, $manager
        ) {
            // Gesperrt gelesen: Zwei gleichzeitige Meldungen mit derselben
            // Kennung dürfen nicht beide durchkommen.
            $key = FamilyAccessKey::whereKey($key->getKey())->lockForUpdate()->first();

            $kennung = $daten['kennung'] ?? null;
            if ($kennung !== null && $kennung !== '' && $kennung === $key->last_kennung) {
                return response()->json(['erkannt' => true, 'doppelt' => true, 'eingetragen' => []]);
            }

            $katalog = Product::get(['id', 'name', 'name_normalized'])->keyBy('name_normalized');
            $liste = $manager->current($key->user);
            $namen = [];

            foreach ($splitter->split($artikel, fn (string $wort) => $katalog->has(Product::normalize($wort))) as $zeile) {
                $eingabe = $this->schreibweise($parser->parse($zeile), $katalog);

                $namen[] = $manager->addOrMerge(liste: $liste, eingabe: $eingabe, source: 'voice')->raw_name;
            }

            $key->forceFill(['last_used_at' => now(), 'last_kennung' => $kennung ?: $key->last_kennung])->save();

            if ($namen !== []) {
                ActivityLog::create([
                    'family_id' => $key->family_id,
                    'user_id' => $key->user_id,
                    'action' => 'list.zuruf',
                    'subject_type' => 'shopping_list',
                    'subject_id' => $liste->getKey(),
                    'meta' => ['artikel' => $namen, 'geraet' => $daten['geraet'] ?? null],
                ]);
            }

            return response()->json(['erkannt' => true, 'eingetragen' => $namen]);
        }));
    }

    /**
     * Alexa liefert alles klein. Kennt der Katalog den Artikel, gilt seine
     * Schreibweise ("creme fraiche" wird nicht gefunden, "milch" schon und
     * wird "Milch"); sonst wird der erste Buchstabe groß -- deutsche
     * Artikelnamen sind fast immer Substantive.
     *
     * @param  Collection<string, Product>  $katalog
     */
    protected function schreibweise(ParsedItem $eingabe, $katalog): ParsedItem
    {
        $name = $katalog->get(Product::normalize($eingabe->name))?->name ?? Str::ucfirst($eingabe->name);

        return new ParsedItem(
            name: $name,
            amount: $eingabe->amount,
            amountRaw: $eingabe->amountRaw,
            unit: $eingabe->unit,
            note: $eingabe->note,
        );
    }
}
