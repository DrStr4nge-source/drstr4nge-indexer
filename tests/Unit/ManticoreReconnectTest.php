<?php
namespace Tests\Unit;

use App\Services\Search\Manticore;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Verbindung, die beim ersten Befehl "MySQL server has gone away" wirft.
 * So verhält sich Manticore, wenn es eine untätige Verbindung geschlossen hat.
 */
class SterbendeVerbindung
{
    public static int $gebaut = 0;
    public array $log = [];

    public function __construct(private bool $tot)
    {
        self::$gebaut++;
    }

    public function exec(string $sql)
    {
        if ($this->tot) {
            throw new PDOException('MySQL server has gone away');
        }
        $this->log[] = $sql;
        return 0;
    }

    public function prepare(string $sql)
    {
        if ($this->tot) {
            throw new PDOException('MySQL server has gone away');
        }
        $this->log[] = $sql;        // upsert() läuft über prepare(), nicht über exec()
        return new class($sql) {
            public function __construct(private string $sql) {}
            public function execute(array $params = []): bool { return true; }
            public function columnCount(): int { return 0; }
            public function fetchAll($mode = null): array { return []; }
        };
    }
}

class ManticoreReconnectTest extends TestCase
{
    private function zeile(int $id = 1): array
    {
        return ['id' => $id, 'name' => 'Test.Release.2026', 'category_id' => 2000, 'posted_at' => 1700000000, 'size' => 1024];
    }

    public function test_abgerissene_verbindung_wird_neu_aufgebaut(): void
    {
        SterbendeVerbindung::$gebaut = 0;
        $erste = true;
        $m = new Manticore('releases_idx', 10000, function () use (&$erste) {
            $c = new SterbendeVerbindung($erste);
            $erste = false;
            return $c;
        });

        $m->upsert([$this->zeile()]);   // darf nicht werfen

        $this->assertSame(2, SterbendeVerbindung::$gebaut, 'Es muss genau einmal neu verbunden werden.');
    }

    public function test_dauerhaft_toter_server_wirft_und_versucht_nicht_endlos(): void
    {
        SterbendeVerbindung::$gebaut = 0;
        $m = new Manticore('releases_idx', 10000, fn () => new SterbendeVerbindung(true));

        $this->expectException(PDOException::class);
        try {
            $m->upsert([$this->zeile(2)]);
        } finally {
            $this->assertSame(2, SterbendeVerbindung::$gebaut, 'Höchstens ein zweiter Versuch.');
        }
    }

    public function test_echter_sql_fehler_wird_nicht_als_abriss_behandelt(): void
    {
        $m = new Manticore('releases_idx', 10000, fn () => new class {
            public function exec(string $sql) { throw new PDOException("unknown column 'quatsch'"); }
            public function prepare(string $sql) { throw new PDOException("unknown column 'quatsch'"); }
        });

        $this->expectExceptionMessageMatches('/unknown column/');
        $m->upsert([$this->zeile(3)]);
    }

    public function test_eingespritzte_verbindung_wird_nie_verworfen(): void
    {
        // Bestehende Tests spritzen ein Objekt ein (keine Fabrik). Das darf nicht weggeworfen werden,
        // es liesse sich nicht wieder aufbauen.
        $fest = new SterbendeVerbindung(false);
        SterbendeVerbindung::$gebaut = 0;
        $m = new Manticore('releases_idx', 10000, $fest);

        $m->upsert([$this->zeile(4)]);

        $this->assertSame(0, SterbendeVerbindung::$gebaut, 'Keine neue Verbindung bei festem Objekt.');
        $this->assertCount(1, $fest->log);
    }
}
