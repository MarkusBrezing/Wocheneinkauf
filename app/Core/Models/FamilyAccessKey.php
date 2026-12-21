<?php

namespace App\Core\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Zugangsschlüssel einer Familie für Dienste ohne Anmeldung (Home Assistant).
 *
 * Bewusst ohne FamilyScope: Der Schlüssel wird gesucht, BEVOR ein
 * Familienkontext feststeht -- er ist es ja, der ihn festlegt. Die
 * Familienseite liest Schlüssel deshalb nur über $family->accessKeys().
 *
 * Ein Schlüssel kann nur eines: Artikel auf die aktive Liste seiner Familie
 * setzen. Lesen und Löschen gehen damit nicht.
 */
#[Fillable(['name'])]
#[Hidden(['key_hash'])]
class FamilyAccessKey extends Model
{
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function hashKey(string $schluessel): string
    {
        return hash('sha256', $schluessel);
    }

    /**
     * Neuen Schlüssel anlegen. Der Klartext existiert nur im Rückgabewert.
     *
     * @return array{key: self, klartext: string}
     */
    public static function erzeugen(Family $family, User $user, string $name): array
    {
        // 48 Zeichen aus [A-Za-z0-9]: rund 285 Bit -- Raten ist aussichtslos,
        // und der Schlüssel passt ohne Escaping in jede YAML-Datei.
        $klartext = Str::random(48);

        $key = new self(['name' => $name]);
        $key->family_id = $family->getKey();
        $key->user_id = $user->getKey();
        $key->key_hash = static::hashKey($klartext);
        $key->save();

        return ['key' => $key, 'klartext' => $klartext];
    }

    /**
     * Den gültigen Schlüssel zu einem Klartext, oder null.
     */
    public static function finde(?string $klartext): ?self
    {
        if ($klartext === null || $klartext === '' || strlen($klartext) > 200) {
            return null;
        }

        return static::query()->aktiv()->where('key_hash', static::hashKey($klartext))->first();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAktiv(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }
}
