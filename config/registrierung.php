<?php

/*
 * Wer ein Konto anlegen darf, und wie sich die Registrierung gegen Bots wehrt.
 *
 * Alles ohne fremde Dienste: kein reCAPTCHA, kein hCaptcha. Die Anwendung
 * bindet nichts von anderen Servern ein, und dabei bleibt es -- sonst bräuchte
 * die Datenschutzerklärung einen Abschnitt mehr und die Startseite ein
 * Einwilligungsbanner.
 */
return [

    /*
     * Offen: Jeder darf ein Konto mit eigener Familie anlegen. Geschlossen:
     * Neue Konten entstehen nur noch über eine Einladung -- für eine
     * Installation, die nur eine Familie nutzt, der wirksamste Schutz.
     */
    'offen' => (bool) env('REGISTRIERUNG_OFFEN', true),

    /*
     * Ein Mensch braucht für Name, Adresse und zweimal Passwort deutlich
     * länger. Ein Bot schickt das Formular ab, kaum dass es geladen ist.
     */
    'mindestsekunden' => 3,

    /*
     * Neue Konten je IP-Adresse und Stunde. Gezählt werden angelegte Konten,
     * nicht Versuche: Wer sich beim Passwort vertippt, verbraucht nichts.
     */
    'je_stunde' => 3,

    /*
     * Nach so vielen Tagen ohne Bestätigung der E-Mail-Adresse wird ein neues
     * Konto samt seiner leeren Familie entfernt.
     */
    'vorlaeufig_tage' => 7,

];
