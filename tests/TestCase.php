<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Die Tests gehören nicht auf den laufenden Server.
     *
     * Dort ist die Konfiguration zwischengespeichert (update.sh ruft config:cache auf). Dann gelten die
     * Vorgaben aus phpunit.xml nicht mehr: Die Tests laufen als "production" gegen die echte Datenbank,
     * legen dort Test-Releases an, warten auf die Zeilensperren des Crawlers und bleiben minutenlang
     * hängen. Genau das ist am 09.12.2026 passiert. Darum wird hier abgebrochen, bevor etwas startet.
     */
    protected function setUp(): void
    {
        if (is_file(dirname(__DIR__) . '/bootstrap/cache/config.php')) {
            $this->fail('Abgebrochen: Die Konfiguration ist zwischengespeichert, die Tests würden die echte '
                . 'Datenbank benutzen. Tests nur in einer eigenen Kopie ausführen, nie auf dem laufenden Server.');
        }
        parent::setUp();
    }
}
