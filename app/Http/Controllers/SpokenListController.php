<?php

namespace App\Http\Controllers;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductGroup;
use App\Modules\Catalog\Services\ProductCategorizer;
use App\Modules\ShoppingList\Models\ShoppingListItem;
use App\Modules\ShoppingList\Services\ItemTextParser;
use App\Modules\ShoppingList\Services\ShoppingListManager;
use App\Modules\ShoppingList\Services\SpokenListSplitter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Mehrere Artikel auf einmal -- gesprochen über den Mikrofonknopf oder
 * diktiert bzw. getippt in das Feld "Mehrere auf einmal".
 *
 * Zwei Schritte mit Absicht: Erst zeigt die Vorschau, was verstanden wurde,
 * dann trägt der Mehrfach-Eintrag nur das Bestätigte ein. Spracherkennung
 * irrt ("Mehl" und "Meer"), und ein falscher Eintrag auf der Familienliste
 * ärgert mehr als ein Fingertipp.
 *
 * Rechte wie bei der Einzeleingabe: jedes Mitglied, auch 'child'.
 */
class SpokenListController extends Controller
{
    /** Wohin es nach dem Eintragen zurückgeht. */
    protected const ZIELE = ['liste' => 'einkaufsliste.index', 'einkaufen' => 'einkaufsliste.einkaufen'];

    public function __construct(
        protected ShoppingListManager $manager,
        protected ItemTextParser $parser,
        protected SpokenListSplitter $splitter,
        protected ProductCategorizer $categorizer,
    ) {}

    /**
     * Den Satz zerlegen und zeigen, was daraus würde. Schreibt nichts.
     *
     * Antwortet dem Skript mit dem fertigen HTML der Vorschau, nicht mit
     * Rohdaten: So gibt es das Markup nur einmal, und ohne JavaScript zeigt
     * dieselbe Vorschau eben auf einer eigenen Seite.
     */
    public function preview(Request $request)
    {
        $this->currentFamily($request);

        $daten = $request->validate([
            'satz' => ['required', 'string', 'max:2000'],
            'ziel' => ['nullable', 'in:'.implode(',', array_keys(self::ZIELE))],
        ]);

        $ziel = $daten['ziel'] ?? 'liste';
        $zeilen = $this->zeilen($request, $daten['satz']);

        $ansicht = [
            'zeilen' => $zeilen,
            'satz' => $daten['satz'],
            'ziel' => $ziel,
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'anzahl' => count($zeilen),
                'html' => view('einkaufsliste.partials.sprache-vorschau', $ansicht)->render(),
            ]);
        }

        return view('einkaufsliste.mehrere', $ansicht);
    }

    /**
     * Die bestätigten Zeilen eintragen -- alle oder keine.
     */
    public function store(Request $request)
    {
        $this->currentFamily($request);

        $daten = $request->validate([
            'zeilen' => ['required', 'array', 'max:'.SpokenListSplitter::HOECHSTENS],
            'zeilen.*.an' => ['nullable', 'boolean'],
            'zeilen.*.text' => ['nullable', 'string', 'max:200'],
            'zeilen.*.menge' => ['nullable', 'string', 'max:40'],
            'ziel' => ['nullable', 'in:'.implode(',', array_keys(self::ZIELE))],
        ]);

        $ziel = self::ZIELE[$daten['ziel'] ?? 'liste'];

        // Ein abgewähltes Kästchen schickt der Browser nicht -- fehlt "an",
        // ist die Zeile abgewählt. Leere Namen fallen ebenso weg.
        $gewaehlt = collect($daten['zeilen'])
            ->filter(fn ($zeile) => ! empty($zeile['an']) && trim($zeile['text'] ?? '') !== '')
            ->values();

        if ($gewaehlt->isEmpty()) {
            return redirect()->route($ziel)->with('status', 'Nichts ausgewählt — die Liste ist unverändert.');
        }

        $liste = $this->manager->current($request->user());

        // Eine Transaktion um alles: Bricht Zeile fünf ab, stehen nicht vier
        // halb eingetragene Artikel auf der Liste, die man dann sucht.
        $namen = DB::transaction(fn () => $gewaehlt->map(function ($zeile) use ($liste) {
            $eingabe = $this->parser->parse(trim(($zeile['menge'] ?? '').' '.$zeile['text']));

            return $this->manager->addOrMerge(liste: $liste, eingabe: $eingabe)->raw_name;
        }));

        $anzahl = $namen->count();

        return redirect()->route($ziel)->with('status', ($anzahl === 1
            ? $namen->first().' steht auf der Liste.'
            : $anzahl.' Artikel stehen auf der Liste: '.$namen->implode(', ').'.'));
    }

    /**
     * Je Zeile: wie sie eingetragen würde, ob der Katalog sie kennt, in
     * welche Warengruppe sie fiele und ob sie schon offen auf der Liste steht.
     *
     * @return list<array{menge: string, text: string, katalog: bool, gruppe: ?string, vorhanden: ?string}>
     */
    protected function zeilen(Request $request, string $satz): array
    {
        // Der Katalog als Nachschlagetabelle -- für "Milch Eier Butter" ohne
        // Komma, und damit nicht jede Zeile einzeln die Datenbank fragt.
        $katalog = Product::get(['id', 'name_normalized', 'product_group_id'])->keyBy('name_normalized');
        $gruppen = ProductGroup::pluck('label', 'id');
        $offen = $this->manager->current($request->user())->items()->offen()->get();

        $zeilen = [];

        foreach ($this->splitter->split($satz, fn (string $wort) => $katalog->has(Product::normalize($wort))) as $zeile) {
            $eingabe = $this->parser->parse($zeile);
            $vergleich = Product::normalize($eingabe->name);
            $produkt = $katalog->get($vergleich);

            $gruppe = $produkt?->product_group_id !== null
                ? $gruppen->get($produkt->product_group_id)
                : $this->categorizer->categorize($eingabe->name)?->label;

            $vorhanden = $offen->first(fn (ShoppingListItem $item) => ($produkt !== null && $item->product_id === $produkt->id)
                || $item->vergleichsname() === $vergleich);

            $zeilen[] = [
                'menge' => trim(($eingabe->amountRaw ?? ShoppingListItem::formatiereMenge($eingabe->amount)).' '.($eingabe->unit ?? '')),
                'text' => $eingabe->note === null ? $eingabe->name : $eingabe->name.', '.$eingabe->note,
                'katalog' => $produkt !== null,
                'gruppe' => $gruppe,
                'vorhanden' => $vorhanden?->mengeAnzeige() ?: ($vorhanden ? 'ohne Menge' : null),
            ];
        }

        return $zeilen;
    }
}
