<?php
namespace Tests\Feature;

use App\Models\Newsgroup;
use App\Models\Release;
use App\Models\User;
use App\Services\Nzb;
use App\Services\NzbImport;
use App\Services\ReleaseBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class NzbImportTest extends TestCase
{
    use RefreshDatabase;

    private const NAME = 'Echter.Film.2026.German.1080p.WEB.h264-GRP';
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/nzb' . bin2hex(random_bytes(5));
        mkdir($this->dir);
        config(['indexer.nzb_import_path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function nzb(?string $pw = 'ge&heim', string $gruppe = 'alt.zufall', int $teile = 300, string $id = 'a', int $fehlt = 0): string
    {
        $hex = str_repeat('26e2e7e1', 6);
        $x = '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE nzb PUBLIC "-//newzBin//DTD NZB 1.1//EN" "http://www.newzbin.com/DTD/nzb/nzb-1.1.dtd"><nzb xmlns="http://www.newzbin.com/DTD/2003/nzb">';
        $x .= $pw === null ? '' : '<head><meta type="password">' . htmlspecialchars($pw) . '</meta></head>';
        foreach (["$hex.rar" => $teile, "$hex.par2" => 1] as $datei => $n) {
            $x .= "<file poster=\"X &lt;a@b.c&gt;\" date=\"1798536279\" subject=\"$datei\"><groups><group>$gruppe</group></groups><segments>";
            for ($i = 1; $i <= $n; $i++) {
                $x .= $datei === "$hex.rar" && $i > 1 && $i <= $fehlt + 1 ? '' : "<segment bytes=\"1000000\" number=\"$i\">$id$n.$i@x</segment>";
            }
            $x .= '</segments></file>';
        }
        return $x . '</nzb>';
    }

    private function lege(string $datei, string $inhalt): void
    {
        file_put_contents("$this->dir/$datei", $inhalt);
        touch("$this->dir/$datei", time() - 60);
    }

    public function test_ordner_wird_eingelesen_und_das_passwort_bleibt(): void
    {
        $this->lege(self::NAME . ' (1).nzb', $this->nzb());
        $this->artisan('indexer:import-nzb')->expectsOutputToContain('1 neu, 0 schon vorhanden, 0 von der Blacklist gesperrt, 0 Fehler')->assertSuccessful();

        $r = Release::visible()->sole();
        $this->assertSame(self::NAME, $r->name);
        $this->assertSame(100, (int) $r->completion);
        $this->assertSame(301000000, (int) $r->size);
        $this->assertSame([], glob("$this->dir/*.nzb"));
        $this->assertArrayNotHasKey('nzb_password', $r->toArray());

        // Die ausgelieferte NZB wieder lesen: gleiche Artikel, Gruppe und Passwort
        file_put_contents("$this->dir/aus.xml", Nzb::build($r));
        $n = NzbImport::read("$this->dir/aus.xml");
        $this->assertSame('ge&heim', $n['password']);
        $this->assertSame(['alt.zufall'], $n['groups']);
        $this->assertEquals($r->files, $n['files']);

        // Die unbekannte Gruppe wird nicht gecrawlt
        $g = Newsgroup::sole();
        $this->assertTrue($g->removed);
        $this->assertFalse((bool) $g->active);
    }

    public function test_mit_passwort_ueberlebt_neu_einordnen_und_aufraeumen(): void
    {
        $this->lege('Film.Password.2026.German.1080p.WEB.h264-GRP.nzb', $this->nzb());
        $this->artisan('indexer:import-nzb')->assertSuccessful();
        $r = Release::sole();
        $this->assertSame('ok', $r->status);
        app(ReleaseBuilder::class)->classify($r);
        $r->created_at = now()->subDays(20);
        $r->save();
        $this->artisan('indexer:recategorize')->assertSuccessful();
        $this->artisan('indexer:cleanup')->assertSuccessful();
        $this->assertSame(1, Release::visible()->count());
    }

    public function test_doppelte(): void
    {
        $g = Newsgroup::create(['name' => 'alt.zufall', 'active' => true]);
        $this->lege(self::NAME . '.nzb', $this->nzb());
        $this->artisan('indexer:import-nzb')->assertSuccessful();
        $this->assertSame($g->id, Release::sole()->newsgroup_id);
        $this->lege('Anderer.Name.2026-X.nzb', $this->nzb());                // gleiche Artikel
        $this->lege(self::NAME . '.nzb', $this->nzb(id: 'neu'));              // gleicher Name, gleiche Größe
        $this->artisan('indexer:import-nzb')->expectsOutputToContain('0 neu, 2 schon vorhanden')->assertSuccessful();
        $this->assertSame(1, Release::count());
        $this->assertSame([], glob("$this->dir/*.nzb"));
    }

    public function test_kaputte_und_boese_dateien(): void
    {
        $this->lege('abgebrochen.Film.2026.nzb', substr($this->nzb(), 0, 9000));
        $this->lege('text.nzb', 'hallo');
        $this->lege('leer.nzb', '');
        $this->lege('ohne.nzb', '<nzb><file subject="x"><groups><group>a.b</group></groups><segments/></file></nzb>');
        file_put_contents("$this->dir/geheim.txt", 'GEHEIMER-INHALT');
        $this->lege('xxe.Film.2026.nzb', '<!DOCTYPE nzb [<!ENTITY e SYSTEM "file://' . $this->dir . '/geheim.txt">]><nzb><head><meta type="password">&e;</meta></head><file poster="p" date="1" subject="a.rar"><groups><group>a.b</group></groups><segments><segment bytes="200000000" number="1">aaa@x</segment></segments></file></nzb>');
        $this->artisan('indexer:import-nzb')->assertSuccessful();
        $this->assertCount(4, glob("$this->dir/fehler/*.nzb"));
        $this->assertStringNotContainsString('GEHEIMER', (string) Release::first()?->nzb_password);
    }

    public function test_frische_dateien_warten_und_unvollstaendige_bleiben_unsichtbar(): void
    {
        file_put_contents("$this->dir/Neu.Film.2026-A.nzb", $this->nzb());
        $this->artisan('indexer:import-nzb')->expectsOutputToContain('0 neu')->assertSuccessful();
        $this->assertFileExists("$this->dir/Neu.Film.2026-A.nzb");
        file_put_contents("$this->dir/Neu.Film.2026-A.nzb", $this->nzb(fehlt: 100));
        $this->artisan('indexer:import-nzb', ['pfad' => $this->dir])->expectsOutputToContain('unvollständig: 66 %')->assertSuccessful();
        $this->assertFileExists("$this->dir/Neu.Film.2026-A.nzb", 'bei eigenem Pfad wird nichts gelöscht');
        $this->assertSame(0, Release::visible()->count());
    }

    public function test_upload_nur_fuer_admins(): void
    {
        $f = fn () => ['nzb' => [UploadedFile::fake()->createWithContent(self::NAME . '.nzb', $this->nzb(null)), UploadedFile::fake()->createWithContent('kaputt.nzb', 'x')]];
        $this->actingAs(User::factory()->create())->post(route('admin.nzb.store'), $f())->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->post(route('admin.nzb.store'), $f())->assertRedirect(route('admin.nzb'))->assertSessionHas('status', '1 neu, 0 schon vorhanden, 0 von der Blacklist gesperrt, 1 Fehler.');
        $r = Release::visible()->sole();
        $this->assertFalse($r->inspected, 'ohne Passwort wird noch auf Verschlüsselung geprüft');
        $this->get(route('admin.nzb'))->assertOk()->assertSee(self::NAME)->assertSee('nzb-import', false);
    }

    public function test_name_aus_dem_dateinamen(): void
    {
        $this->assertSame(['A.B-C', null], NzbImport::nameFrom('A.B-C_1_.nzb'));
        $this->assertSame(['A.B-C', 'x{y'], NzbImport::nameFrom('A.B-C{{x{y}}.NZB'));
        $this->assertSame(['Film (2026)', null], NzbImport::nameFrom('Film (2026).nzb'));
    }
}
