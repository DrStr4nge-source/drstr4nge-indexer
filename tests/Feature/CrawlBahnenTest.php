<?php
namespace Tests\Feature;

use App\Models\Newsgroup;
use App\Models\Release;
use App\Services\Nntp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Die zwei Bahnen des Crawlers: --head liest nur das Neueste und merkt den Rest,
 * --helper liest nur Rückstand. Zusammen muss am Ende jeder Artikel genau einmal gelesen sein.
 */
class CrawlBahnenTest extends TestCase
{
    use RefreshDatabase;

    private FalscherServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        // Ein Abruf hat mindestens 1000 Artikel (--batch), darum die grossen Zahlen
        config(['indexer.crawl_head' => 2000, 'indexer.crawl_chunk' => 1500, 'indexer.backfill' => 100000,
            'indexer.backfill_days' => 0, 'indexer.min_size_mb' => [], 'indexer.nntp.connections' => 1]);
        $this->server = new FalscherServer(1, 5000);
        $this->app->instance(Nntp::class, $this->server);
    }

    private function gelesen(): array
    {
        $alle = array_merge(...array_map(fn ($b) => range($b[0], $b[1]), $this->server->abrufe)) ?: [];
        sort($alle);
        return $alle;
    }

    public function test_head_liest_nur_das_neueste_und_merkt_den_rest(): void
    {
        $g = Newsgroup::create(['name' => 'alt.test', 'active' => true, 'last_article' => 10]);

        $this->artisan('indexer:crawl', ['--group' => 'alt.test', '--head' => true, '--batch' => 1000])->assertSuccessful();

        // Rückstand 11-3000 gemerkt, gelesen wurden nur die neuesten 2000
        $this->assertSame(range(3001, 5000), $this->gelesen());
        $g->refresh();
        $this->assertSame(5000, (int) $g->last_article);
        $this->assertSame(2990, $g->backfillOpen());
    }

    public function test_helper_holt_den_gemerkten_rest_ohne_etwas_doppelt_zu_lesen(): void
    {
        $g = Newsgroup::create(['name' => 'alt.test', 'active' => true, 'last_article' => 10]);
        $this->artisan('indexer:crawl', ['--group' => 'alt.test', '--head' => true, '--batch' => 1000])->assertSuccessful();

        $this->artisan('indexer:crawl', ['--group' => 'alt.test', '--helper' => true, '--batch' => 1000, '--minutes' => 0])->assertSuccessful();

        $this->assertSame(range(11, 5000), $this->gelesen(), 'jeder Artikel genau einmal');
        $this->assertSame(0, $g->fresh()->backfillOpen());
    }

    public function test_neue_artikel_waehrend_der_rueckstand_noch_offen_ist(): void
    {
        $g = Newsgroup::create(['name' => 'alt.test', 'active' => true, 'last_article' => 10]);
        $this->artisan('indexer:crawl', ['--group' => 'alt.test', '--head' => true, '--batch' => 1000])->assertSuccessful();

        // Der Server bekommt 500 neue Artikel, bevor irgendein Rückstand gelesen ist
        $this->server->high = 5500;
        $this->artisan('indexer:crawl', ['--group' => 'alt.test', '--head' => true, '--batch' => 1000])->assertSuccessful();

        $this->assertSame(range(3001, 5500), $this->gelesen());
        $this->assertSame(2990, $g->fresh()->backfillOpen(), 'der alte Rückstand bleibt gemerkt');
    }

    public function test_ohne_head_liest_ein_prozess_wie_bisher_beides(): void
    {
        $g = Newsgroup::create(['name' => 'alt.test', 'active' => true, 'last_article' => 10]);

        $this->artisan('indexer:crawl', ['--group' => 'alt.test', '--batch' => 1000, '--minutes' => 0])->assertSuccessful();

        $this->assertSame(range(11, 5000), $this->gelesen());
        $this->assertSame(0, $g->fresh()->backfillOpen());
    }
}

/** Usenet-Server ohne Netz: liefert zu jedem Artikel eine Zeile und merkt sich, was abgerufen wurde. */
class FalscherServer extends Nntp
{
    /** @var array<int,array{0:int,1:int}> */
    public array $abrufe = [];

    public function __construct(public int $low, public int $high) {}

    public function connect(int $timeout = 30): void {}

    public function close(): void {}

    public function group(string $name): array
    {
        return [$this->low, $this->high];
    }

    public function xover(int $from, int $to): array
    {
        $to = min($to, $this->high);
        $this->abrufe[] = [$from, $to];
        $rows = [];
        for ($n = $from; $n <= $to; $n++) {
            $rows[] = [$n, sprintf('Test.Release.%03d.1080p.WEB.h264-GRP "t%03d.rar" yEnc (1/1)', $n, $n), 'poster@x',
                'Thu, 29 Oct 2026 12:00:00 +0000', "<a$n@x>", '', 5_000_000, 100];
        }
        return $rows;
    }
}
