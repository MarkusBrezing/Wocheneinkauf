<?php

namespace App\Http\Controllers;

use App\Core\Models\ActivityLog;
use App\Core\Models\FamilyAccessKey;
use Illuminate\Http\Request;

/**
 * Zugangsschlüssel der Familie anlegen und widerrufen -- für Home Assistant,
 * das Alexa-Zurufe an /api/zuruf weiterreicht.
 *
 * Nur Owner und Admin: Ein Schlüssel schreibt im Namen der Person, die ihn
 * angelegt hat, auf die Liste der ganzen Familie.
 */
class AccessKeyController extends Controller
{
    /** Mehr braucht kein Haushalt; schützt vor versehentlichem Dauerklicken. */
    protected const HOECHSTENS = 10;

    public function store(Request $request)
    {
        $family = $this->currentFamily($request);
        $this->requireAdmin($request, $family);

        $daten = $request->validate([
            'name' => ['required', 'string', 'max:60'],
        ]);

        if ($family->accessKeys()->aktiv()->count() >= self::HOECHSTENS) {
            return back()->withErrors(['name' => 'Höchstens '.self::HOECHSTENS.' Schlüssel. Bitte erst einen widerrufen.']);
        }

        ['key' => $key, 'klartext' => $klartext] = FamilyAccessKey::erzeugen($family, $request->user(), $daten['name']);

        ActivityLog::create([
            'family_id' => $family->getKey(),
            'user_id' => $request->user()->getKey(),
            'action' => 'access_key.created',
            'subject_type' => 'family_access_key',
            'subject_id' => $key->getKey(),
            'meta' => ['name' => $key->name],
        ]);

        // Der Klartext existiert nur in dieser Antwort; die Datenbank kennt
        // bloss seinen Hash. Deshalb einmalig im Flash, wie beim Einladungslink.
        return back()
            ->with('neuer_schluessel', $klartext)
            ->with('status', 'Schlüssel „'.$key->name.'“ angelegt. Er wird nur dieses eine Mal angezeigt.');
    }

    public function destroy(Request $request, int $schluessel)
    {
        $family = $this->currentFamily($request);
        $this->requireAdmin($request, $family);

        // Über die Beziehung, damit sich kein fremder Schlüssel widerrufen lässt.
        $key = $family->accessKeys()->aktiv()->whereKey($schluessel)->firstOrFail();
        $key->forceFill(['revoked_at' => now()])->save();

        ActivityLog::create([
            'family_id' => $family->getKey(),
            'user_id' => $request->user()->getKey(),
            'action' => 'access_key.revoked',
            'subject_type' => 'family_access_key',
            'subject_id' => $key->getKey(),
            'meta' => ['name' => $key->name],
        ]);

        return back()->with('status', 'Schlüssel „'.$key->name.'“ widerrufen.');
    }
}
