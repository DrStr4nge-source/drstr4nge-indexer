<?php
namespace Tests\Feature;

use App\Models\Newsgroup;
use App\Models\Release;
use App\Services\Search\Manticore;
use App\Services\Search\ReleaseIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Ein Release verschwindet aus dem Index meist nicht durch Löschen, sondern durch Umklassifizieren
 * (Prüfung findet ein Passwort -> status='passworded'). Diese Bewegung muss mitgezählt werden.
 */
class IndexBewegungTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['indexer.manticore.enabled' => true]);
        ReleaseIndex::useClient(new Manticore('releases_idx', 10000, new StilleVerbindung()));
        ReleaseIndex::zaehlerSchreiben();               // Reste aus dem vorherigen Test ablegen ...
        Cache::flush();                                 // ... und mit wegwerfen
    }

    protected function tearDown(): void
    {
        ReleaseIndex::useClient(null);
        parent::tearDown();
    }

    private function release(array $o = []): Release
    {
        $g = Newsgroup::firstOrCreate(['name' => 'alt.test']);
        return Release::create(array_merge([
            'guid' => sha1(uniqid('', true)), 'newsgroup_id' => $g->id, 'name' => 'Show.S01E01.1080p',
            'poster' => 'p', 'size' => 5_000_000, 'completion' => 100, 'category_id' => 5040,
            'files' => ['a.rar' => ['total' => 1, 'segs' => [1 => ['id' => 'x@y', 'bytes' => 100]]]],
            'posted_at' => now(),
        ], $o));
    }

    public function test_neues_sichtbares_release_wird_als_rein_gezaehlt(): void
    {
        $this->release();

        $bericht = ReleaseIndex::bewegungsberichtUndReset();
        $this->assertNotNull($bericht);
        $this->assertStringContainsString('1 rein', $bericht);
        $this->assertStringContainsString('0 raus', $bericht);
    }

    public function test_passwortfund_wird_als_raus_mit_grund_gezaehlt(): void
    {
        $r = $this->release();
        ReleaseIndex::bewegungsberichtUndReset();        // Zähler nach dem Anlegen leeren

        $r->status = 'passworded';
        $r->save();

        $bericht = ReleaseIndex::bewegungsberichtUndReset();
        $this->assertNotNull($bericht);
        $this->assertStringContainsString('1 raus', $bericht);
        $this->assertStringContainsString('Passwort', $bericht);
    }

    public function test_wieder_verschleiert_wird_als_grund_erkannt(): void
    {
        $r = $this->release();
        ReleaseIndex::bewegungsberichtUndReset();

        // InspectReleases setzt obfuscated wieder auf true, wenn der echte Name verschleiert aussieht
        $r->obfuscated = true;
        $r->save();

        $bericht = ReleaseIndex::bewegungsberichtUndReset();
        $this->assertStringContainsString('verschleiert', (string) $bericht);
    }

    public function test_ohne_bewegung_kein_bericht(): void
    {
        Cache::flush();
        $this->assertNull(ReleaseIndex::bewegungsberichtUndReset());
    }

    public function test_bericht_setzt_zaehler_zurueck(): void
    {
        $this->release();
        $this->assertNotNull(ReleaseIndex::bewegungsberichtUndReset());
        $this->assertNull(ReleaseIndex::bewegungsberichtUndReset(), 'Zähler müssen nach dem Bericht leer sein.');
    }

    /**
     * Der Grund, warum drei Wochen lang keine einzige "Index-Bewegung" im Log stand:
     * Tests laufen im Arbeitsspeicher, wo increment() einen fehlenden Schlüssel anlegt.
     * Auf dem Server liegt der Zwischenspeicher in der Datenbank, und dort passiert nichts.
     * Dieser Test stellt dieses Verhalten nach, damit die Lücke nicht wiederkommt.
     */
    public function test_zaehler_laeuft_auch_wenn_increment_nichts_anlegt(): void
    {
        Cache::swap(new \Illuminate\Cache\Repository(new DatenbankartigerSpeicher()));
        $this->assertFalse(Cache::increment('gibt.es.nicht'), 'Der nachgestellte Speicher muss sich wie die Datenbank verhalten.');

        $r = $this->release();
        $bericht = ReleaseIndex::bewegungsberichtUndReset();
        $this->assertNotNull($bericht, 'Mit dem Datenbank-Zwischenspeicher wurde gar nicht gezählt.');
        $this->assertStringContainsString('1 rein', $bericht);

        $r->status = 'passworded';
        $r->save();

        $bericht = ReleaseIndex::bewegungsberichtUndReset();
        $this->assertNotNull($bericht);
        $this->assertStringContainsString('1 raus', $bericht);
        $this->assertStringContainsString('Passwort', $bericht);
    }
}

/**
 * Zwischenspeicher, der sich beim Hochzählen wie die Datenbank verhält: Ein fehlender Schlüssel
 * wird nicht angelegt, increment() gibt false zurück. Alles andere kommt vom normalen
 * Arbeitsspeicher-Speicher. Deshalb erben statt die Schnittstelle selbst umzusetzen: So fehlt
 * auch nach einem Laravel-Update keine Methode.
 */
class DatenbankartigerSpeicher extends \Illuminate\Cache\ArrayStore
{
    public function increment($key, $value = 1)
    {
        return $this->get($key) === null ? false : parent::increment($key, $value);
    }
}

/** Manticore-Ersatz, der alles stillschweigend annimmt. */
class StilleVerbindung
{
    public function exec(string $sql) { return 0; }

    public function prepare(string $sql)
    {
        return new class {
            public function execute(array $p = []): bool { return true; }
            public function columnCount(): int { return 0; }
            public function fetchAll($m = null): array { return []; }
        };
    }
}
