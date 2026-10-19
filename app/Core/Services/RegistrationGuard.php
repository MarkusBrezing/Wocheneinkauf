<?php

namespace App\Core\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Die Registrierung gegen Bots (A-01).
 *
 * Vier Hürden, keine davon bei einem fremden Dienst:
 *
 * 1. Geschlossen: Ist die Registrierung zu, entstehen Konten nur noch über
 *    eine Einladung.
 * 2. Honigtopf: ein Feld, das Menschen nicht sehen und Bots ausfüllen, weil
 *    sie jedes Feld ausfüllen.
 * 3. Mindestzeit: Das Formular trägt verschlüsselt den Zeitpunkt, zu dem es
 *    ausgeliefert wurde. Verschlüsselt, damit ein Bot ihn nicht einfach in
 *    die Vergangenheit setzen kann -- und Pflicht, damit er ihn nicht einfach
 *    weglässt.
 * 4. Mengenbremse: höchstens ein paar neue Konten je IP-Adresse und Stunde.
 *
 * Die Meldungen verraten nicht, welche Hürde gegriffen hat. Ein Mensch, der
 * zu schnell war, schickt einfach noch einmal ab; das neu ausgelieferte
 * Formular trägt dann einen frischen Zeitpunkt.
 */
class RegistrationGuard
{
    public const HONEYPOT = 'website';

    public const TIMESTAMP = 'formular_zeit';

    public function isOpen(): bool
    {
        return (bool) config('registrierung.offen', true);
    }

    /** Für das Formular: der verschlüsselte Zeitpunkt der Auslieferung. */
    public function timestampToken(): string
    {
        return Crypt::encryptString((string) now()->getTimestamp());
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function check(array $input, bool $mitEinladung, ?string $ip): void
    {
        if (! $mitEinladung && ! $this->isOpen()) {
            throw ValidationException::withMessages([
                'registrierung' => 'Neue Konten gibt es hier nur mit Einladung. '
                    .'Wer eingeladen wurde, öffnet den Link aus der Einladungsmail.',
            ]);
        }

        if (filled($input[self::HONEYPOT] ?? null)) {
            throw $this->abgelehnt();
        }

        $ausgeliefert = $this->ausgeliefertUm($input[self::TIMESTAMP] ?? null);

        if ($ausgeliefert === null || now()->getTimestamp() - $ausgeliefert < (int) config('registrierung.mindestsekunden', 3)) {
            throw $this->abgelehnt();
        }

        if (RateLimiter::tooManyAttempts($this->schluessel($ip), (int) config('registrierung.je_stunde', 3))) {
            $minuten = (int) ceil(RateLimiter::availableIn($this->schluessel($ip)) / 60);

            throw ValidationException::withMessages([
                'registrierung' => 'Von dieser Verbindung wurden gerade mehrere Konten angelegt. '
                    .'Bitte versuch es in '.max($minuten, 1).' Minuten noch einmal.',
            ]);
        }
    }

    /** Ein angelegtes Konto zählt gegen die Mengenbremse, ein Fehlversuch nicht. */
    public function countRegistration(?string $ip): void
    {
        RateLimiter::hit($this->schluessel($ip), 3600);
    }

    protected function ausgeliefertUm(mixed $token): ?int
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        try {
            $zeit = Crypt::decryptString($token);
        } catch (DecryptException) {
            return null;
        }

        return ctype_digit($zeit) ? (int) $zeit : null;
    }

    protected function abgelehnt(): ValidationException
    {
        return ValidationException::withMessages([
            'registrierung' => 'Das Konto konnte nicht angelegt werden. '
                .'Bitte prüf die Angaben und schick das Formular noch einmal ab.',
        ]);
    }

    protected function schluessel(?string $ip): string
    {
        return 'registrierung|'.($ip ?? 'unbekannt');
    }
}
