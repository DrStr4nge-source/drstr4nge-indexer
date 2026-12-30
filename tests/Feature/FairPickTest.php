<?php
namespace Tests\Feature;

use App\Console\Commands\Probe;
use App\Models\Newsgroup;
use App\Models\Release;
use App\Support\FairPick;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FairPickTest extends TestCase
{
    use RefreshDatabase;

    private function rel(Newsgroup $g, array $o = []): Release
    {
        return Release::create(array_merge(['guid' => sha1(uniqid('', true)), 'newsgroup_id' => $g->id, 'name' => 'x', 'poster' => 'p',
            'size' => 900 * 1048576, 'completion' => 100, 'obfuscated' => true, 'files' => [], 'posted_at' => now()], $o));
    }

    public function test_grosse_gruppe_verdraengt_die_kleine_nicht(): void
    {
        $klein = Newsgroup::create(['name' => 'alt.klein']);
        $gross = Newsgroup::create(['name' => 'alt.gross']);
        $a = $this->rel($klein);
        for ($i = 0; $i < 20; $i++) {
            $this->rel($gross);
        }
        $ids = FairPick::ids(Release::query()->worthNaming(), 5);
        $this->assertCount(5, $ids);
        $this->assertContains($a->id, $ids);
        $this->assertCount(21, FairPick::ids(Release::query(), 100));
    }

    public function test_kleine_verschleierte_und_spam_belegen_keine_plaetze(): void
    {
        $g = Newsgroup::create(['name' => 'alt.test']);
        $this->rel($g, ['size' => 700000]);
        $this->rel($g, ['status' => 'spam']);
        $gut = $this->rel($g);
        $name = $this->rel($g, ['size' => 9000000, 'obfuscated' => false]);
        $this->assertEqualsCanonicalizing([$gut->id, $name->id], FairPick::ids(Release::query()->worthNaming(), 10));
    }

    public function test_probe_nennt_den_weg_eines_betreffs(): void
    {
        $this->assertSame('name', Probe::weg('Film.2026.German.1080p.WEB.h264-GRP [1/9] - "a.rar" yEnc (1/5)'));
        $this->assertSame('gruppiert', Probe::weg('[1/9] - "9f3a7c1e5b2d4f6a8c0e1b3d5f7a9c2e.rar" yEnc (1/5)'));
        $this->assertSame('einzeln', Probe::weg('"9f3a7c1e5b2d4f6a8c0e1b3d5f7a9c2e.rar" yEnc (1/5)'));
        $this->assertSame('zufall', Probe::weg('MzkFdmGbsM32r93V0kmqa7dd'));
        $this->assertSame('verworfen', Probe::weg('kurz'));
    }
}
