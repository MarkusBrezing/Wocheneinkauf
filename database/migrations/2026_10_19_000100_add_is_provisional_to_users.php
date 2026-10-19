<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Vorläufige Konten: registriert, aber die E-Mail-Adresse nie bestätigt.
 *
 * Bots legen Konten an und bestätigen sie nie. Jedes davon bringt eine
 * Familie mit Warengruppen, Regeln und Markt mit -- Datenmüll, den niemand
 * sieht und niemand wegräumt.
 *
 * Warum eine eigene Spalte statt "email_verified_at IS NULL": Wer seine
 * Adresse ändert, verliert die Bestätigung, bis er die neue bestätigt hat
 * (UpdateUserProfileInformation). Ein solches Konto ist echt und darf nicht
 * als Bot-Rest verschwinden. Die Markierung setzt deshalb nur die
 * Registrierung, und nur die erste Bestätigung nimmt sie wieder weg.
 *
 * Bestehende Konten bekommen false: Was vor dem Update existierte, räumt
 * keine Automatik ab.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_provisional')->default(false)->after('email_verified_at');
            $table->index(['is_provisional', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_provisional', 'created_at']);
            $table->dropColumn('is_provisional');
        });
    }
};
