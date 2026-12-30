<?php
namespace Tests\Feature;

use App\Models\Blacklist;
use App\Models\Newsgroup;
use App\Models\Release;
use App\Services\ReleaseBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ein Upload kommt in mehreren Blöcken an. Am Anfang ist er immer zu klein - das darf keine Teile kosten. */
class WachsendeReleasesTest extends TestCase
{
    use RefreshDatabase;

    private function datei(int $n, int $mb, string $poster = 'poster@x'): array
    {
        return [$n, sprintf('"Echter.Film.2026.German.1080p.WEB.h264-GRP.part%02d.rar" yEnc (1/1)', $n), $poster,
            'Thu, 29 Oct 2026 12:00:00 +0000', "<teil$n@x>", '', $mb * 1048576, 100];
    }

    public function test_zu_kleiner_anfang_verliert_keine_teile(): void
    {
        config(['indexer.store_spam' => false, 'indexer.min_size_mb' => [2000 => 120]]);
        $g = Newsgroup::create(['name' => 'alt.test']);
        app(ReleaseBuilder::class)->ingest($g, [$this->datei(1, 100)]);
        $this->assertSame('spam', Release::first()->status);

        app(ReleaseBuilder::class)->ingest($g, [$this->datei(2, 100)]);
        app(ReleaseBuilder::class)->ingest($g, [$this->datei(3, 100)]);

        $r = Release::first();
        $this->assertCount(3, $r->files, 'part01 darf nicht fehlen');
        $this->assertSame(300 * 1048576, (int) $r->size);
        $this->assertSame('ok', $r->status);
    }

    public function test_blacklist_treffer_behalten_keine_artikel_liste(): void
    {
        config(['indexer.store_spam' => false, 'indexer.min_size_mb' => []]);
        $g = Newsgroup::create(['name' => 'alt.test']);
        app(ReleaseBuilder::class)->ingest($g, [$this->datei(1, 200, 'boese@x')]);
        Blacklist::create(['type' => 'poster', 'pattern' => 'boese@*']);
        app(ReleaseBuilder::class)->ingest($g, [$this->datei(2, 200, 'boese@x')]);

        $this->assertSame('spam', Release::first()->status);
        $this->assertSame([], Release::first()->files);
    }

    public function test_verschleiertes_gemisch_waechst_nicht_ueber_die_grenze(): void
    {
        config(['indexer.min_size_mb' => [], 'indexer.max_obfuscated_gb' => 1]);
        $g = Newsgroup::create(['name' => 'alt.test', 'keep_obfuscated' => true]);
        $row = fn (int $n) => [$n, sprintf('[%d/3] - "%s.rar" yEnc (1/2)', $n % 3 + 1, md5((string) $n)), 'poster@x',
            'Thu, 29 Oct 2026 12:00:00 +0000', "<g$n@x>", '', 700 * 1048576, 100];
        $b = app(ReleaseBuilder::class);
        foreach (range(1, 6) as $n) {
            $b->ingest($g, [$row($n)]);
        }
        $r = Release::first();
        $this->assertSame(1, Release::count());
        $this->assertCount(2, $r->files, 'nach Erreichen der Grenze kommt nichts mehr dazu');
        $this->assertSame(0, Release::query()->worthNaming()->count(), 'und es wird nicht mehr geprüft');
    }
}
