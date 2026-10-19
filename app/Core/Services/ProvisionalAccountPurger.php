<?php

namespace App\Core\Services;

use App\Core\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Räumt vorläufige Konten ab: registriert, aber die E-Mail-Adresse nach
 * einer Woche noch immer nicht bestätigt (A-01).
 *
 * Fast immer sind das Bots. Jedes Konto hat bei der Registrierung eine
 * Familie samt Warengruppen, Regeln und Markt bekommen; ohne Aufräumen bliebe
 * die als Datenleiche liegen, auch nachdem jemand das Konto von Hand
 * gelöscht hat.
 *
 * Es gibt keinen Cron (siehe README) -- angestoßen wird das Aufräumen bei
 * jeder Registrierung und jeder Anmeldung. Das genügt: Wo sich niemand
 * registriert oder anmeldet, wächst auch nichts nach.
 */
class ProvisionalAccountPurger
{
    /** Mehr nicht auf einmal: Die Anfrage, die das Aufräumen anstößt, soll nicht warten. */
    protected const JE_DURCHGANG = 25;

    /** Die erste Bestätigung macht ein Konto endgültig. */
    public function confirm(User $user): void
    {
        if ($user->is_provisional) {
            $user->forceFill(['is_provisional' => false])->save();
        }
    }

    /** @return int Zahl der entfernten Konten */
    public function purge(): int
    {
        $konten = User::withTrashed()
            ->where('is_provisional', true)
            ->whereNull('email_verified_at')
            ->where('created_at', '<', now()->subDays((int) config('registrierung.vorlaeufig_tage', 7)))
            ->limit(self::JE_DURCHGANG)
            ->get();

        foreach ($konten as $konto) {
            DB::transaction(function () use ($konto) {
                foreach ($konto->families()->withTrashed()->get() as $familie) {
                    // Nur die Familie, die das Konto allein hat. Wer über eine
                    // Einladung kam, gehört zu einer echten Familie -- die
                    // bleibt, nur die Mitgliedschaft fällt weg.
                    $andere = $familie->users()->where('users.id', '!=', $konto->getKey())->exists();

                    if (! $andere) {
                        $familie->forceDelete();
                    }
                }

                // Endgültig, nicht als Soft Delete: Ein nie bestätigtes Konto
                // hat nichts, was aufzuheben wäre, und die Adresse soll für
                // eine echte Registrierung wieder frei sein.
                $konto->forceDelete();
            });
        }

        return $konten->count();
    }
}
