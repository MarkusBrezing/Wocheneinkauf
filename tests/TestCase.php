<?php

namespace Tests;

use App\Core\Services\RegistrationGuard;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Crypt;

abstract class TestCase extends BaseTestCase
{
    /**
     * Die Felder, die das Registrierungsformular gegen Bots mitschickt: ein
     * leerer Honigtopf und ein Auslieferungszeitpunkt, der lange genug
     * zurückliegt (RegistrationGuard).
     *
     * @return array<string, string>
     */
    protected function registrierungsschutz(int $vorSekunden = 30): array
    {
        return [
            RegistrationGuard::HONEYPOT => '',
            RegistrationGuard::TIMESTAMP => Crypt::encryptString((string) (now()->getTimestamp() - $vorSekunden)),
        ];
    }
}
