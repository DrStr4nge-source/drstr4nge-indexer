<?php
namespace Tests\Feature;

use App\Models\Blacklist;
use App\Models\Release;
use App\Models\Upload;
use App\Models\User;
use App\Services\NzbArchive;
use App\Services\NzbImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class NzbArchivTest extends TestCase
{
    use RefreshDatabase;

    /** Echte RAR-Dateien (RAR 7): zwei kleine NZBs und eine Textdatei; dasselbe mit Passwort; Verknüpfung auf /etc/passwd */
    private const RAR = 'UmFyIRoHAQDz4YLrCwEFBwAGAQGAgIAAQWU4OyoCAwuGAASGAKSDAuCWusOAAAEMbGllc21pY2gudHh0CgMTmXc1a7HVwjdoYWxsbwrfELeAPgIDC5UBBLsBpIMCVGb1Q4AFASB1bnRlci9SYXIuWndlaS4yMDI2Lkdlcm1hbi1YLk5aQgoDE5l3NWux1cI3wQmSNmNDMvZQROKxTUGmwlEeFShEcVkphUCLLFMkSA79FkiIi8YzS3ng3j5NmjGk2m03//o+42p31q1d/HoDP0GIQ6Hec3ZkQIieWHPhv43kBYRk3yGMSyMugyBtiUJ2nJHKGknjYVlrbdipH6yamwQyzB0dRTN+E+EmeG61TnSzbX8ST/Pv6+yVt0X/LRuRWSoFZgDsuIM7OAIDC5UBBLsBpIMCNFmUGYAFARpSYXIuRWlucy4yMDI2Lkdlcm1hbi1YLm56YgoDE5l3NWux1cI3wAiSNmNDMvZQROKxTUGmwgI8KlCI4rJTCoEWWKZIkB36LJERW8YzS3ng3j5NmjGk2m03//o+42p35q1ePPsDPzGIQ6nec3dkQIied/Tjw5byAsIyb6DCJZGXQZA2xKE7TkjjDOTxsKy1tuwUj/ZNTYIY5A6Oopm/SfCTO/dapzpZNr+JJ/np7fCVt0XoWjcislQKzABHTD/pHQIDCwABAO2DAYAAAQV1bnRlcgoDE5l3NWux1cI3HXdWUQMFBAA=';
    private const RAR_PW = 'UmFyIRoHAQDz4YLrCwEFBwAGAQGAgIAAptUilFsCAzygAASGAKSDAkn1Q3uAAwEMbGllc21pY2gudHh0MAEAAw+rdl0MuVRELGtb78RIY9CSUWBEySPsf93VrDXyHjvFSZCeeoBjM4xm4BfokwoDE5l3NWux1cI3fKpqK45tIEClULDvTfW7Xc5F5C7+iKqrBQxBCrc5hL0iRtiNbwIDPKABBLsBpIMC70GhRYADASB1bnRlci9SYXIuWndlaS4yMDI2Lkdlcm1hbi1YLk5aQjABAAMPq3ZdDLlURCxrW+/ESGPQkmeEnvSJl4wdKaEDfJsECYKQnnqAYzOMZuAX6JMKAxOZdzVrsdXCN57UMQ0HcwLujLH3JgHVmhFz8wGW2tkfv6B9k18Qhhuv0akhy5VfuWOr0G5FEAPE/9wDqgZn+7okFLNa049qm2pw9KJ0Jr8mWlDPJq+wYpW9pE3xBYKTv6emh0Q+N3Bse7dAwHcH87c/GhfYtfvVzy9MzSG4j7ES8m+0/MlOjjmiAo0nGvmW/aAIkox/KlFc9gcVor73SkzMdWFG2LrXAMlEKeQNaQIDPKABBLsBpIMCg4Bx+oADARpSYXIuRWlucy4yMDI2Lkdlcm1hbi1YLm56YjABAAMPq3ZdDLlURCxrW+/ESGPQkkkDFUIgi7dqfOOvo8LSPbaQnnqAYzOMZuAX6JMKAxOZdzVrsdXCN/wKGyL1EwGNvwAgtkkIl4o75maAqFqCl0mT8KW/BKB1eI8M256lKypzJPPWX6lVFc95VAXkreWqr7ZVfWl5QdZ8v+XkWcJoVtO3cjUZx6atT+u2flqlkbTkWKu+AEvqDtO79wn7R8M21pQ/UfOlf3fOqOZifR/1PwoRb/OZ1Uz5niF2QeAecgDQ3Po2jKGyuZjvL5N30WSWeQUYssqrk5RHTD/pHQIDCwABAO2DAYAAAQV1bnRlcgoDE5l3NWux1cI3HXdWUQMFBAA=';
    private const RAR_LINK = 'UmFyIRoHAQAzkrXlCgEFBgAFAQGAgAAJVdVKSAIDGwAEC//DAgAAAACAAAEcQm9lc2UuRmlsbS4yMDI2Lkdlcm1hbi1YLm56YgoDE5l3NWsKyy86DwUBAAsvZXRjL3Bhc3N3ZB13VlEDBQQA';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/arch' . bin2hex(random_bytes(5));
        mkdir($this->dir);
        config(['indexer.nzb_import_path' => $this->dir . '/import']);
        mkdir($this->dir . '/import');
    }

    protected function tearDown(): void
    {
        NzbArchive::delete($this->dir);
        Blacklist::flush();
        parent::tearDown();
    }

    private function nzb(string $id): string
    {
        return '<nzb><file poster="p" date="1798536279" subject="a.rar (1/1)"><groups><group>a.b.c</group></groups><segments><segment bytes="900000000" number="1">' . $id . '@x</segment></segments></file></nzb>';
    }

    private function zip(array $dateien, ?string $pw = null): string
    {
        $p = $this->dir . '/' . bin2hex(random_bytes(4)) . '.zip';
        $z = new \ZipArchive();
        $z->open($p, \ZipArchive::CREATE);
        foreach ($dateien as $n => $inhalt) {
            $z->addFromString($n, $inhalt);
            $pw && $z->setEncryptionName($n, \ZipArchive::EM_AES_256, $pw);
        }
        $z->close();
        return $p;
    }

    private function uploader(): User
    {
        $u = User::factory()->create();
        $u->forceFill(['uploader_since' => now()])->save();
        return $u;
    }

    private function rar(string $b64): string
    {
        if (!trim((string) shell_exec('command -v bsdtar'))) {
            $this->markTestSkipped('bsdtar fehlt');
        }
        $p = $this->dir . '/x.rar';
        file_put_contents($p, base64_decode($b64));
        return $p;
    }

    public function test_uploader_laedt_ein_zip_hoch(): void
    {
        Blacklist::create(['type' => 'name_regex', 'pattern' => '^(?!.*(german|deutsch))']);
        Blacklist::flush();
        $zip = $this->zip(['Eins.2026.German-X.nzb' => $this->nzb('1'), 'ordner/Zwei.2026.German-X.nzb' => $this->nzb('2'), 'a/Drei.2026.FRENCH-X.nzb' => $this->nzb('3'),
            'Kaputt.German.nzb' => 'x', '__MACOSX/._Eins.2026.German-X.nzb' => 'x', 'liesmich.txt' => 'x']);
        $u = $this->uploader();
        $this->actingAs($u)->post(route('uploads.store'), ['nzb' => [UploadedFile::fake()->createWithContent('20261230222404.nzb.zip', file_get_contents($zip))]])
            ->assertSessionHas('status', '2 neu, 0 schon vorhanden, 1 von der Blacklist gesperrt, 1 Fehler.');
        $this->assertSame(['Eins.2026.German-X', 'Zwei.2026.German-X'], Release::visible()->orderBy('name')->pluck('name')->all());
        $this->assertSame(2, Upload::where('user_id', $u->id)->where('counts', true)->count());
        $this->assertSame([], glob(sys_get_temp_dir() . '/nzb-aus-*'));
        $this->get(route('uploads'))->assertOk()->assertSee('.nzb,.zip,.rar', false);
    }

    public function test_rar(): void
    {
        $u = $this->uploader();
        [$zahl, , $lesbar] = app(NzbImport::class)->archive($this->rar(self::RAR), 'sammlung.rar', $u);
        $this->assertTrue($lesbar);
        $this->assertSame(2, $zahl[NzbImport::NEU]);
        $this->assertSame(['Rar.Eins.2026.German-X', 'Rar.Zwei.2026.German-X'], Release::visible()->orderBy('name')->pluck('name')->all());
    }

    public function test_was_nicht_geht_wird_erklaert(): void
    {
        $faelle = [
            [$this->zip(['A.German.nzb' => $this->nzb('1')], 'geheim'), 'a.zip', 'Passwort'],
            [$this->zip(['nur.txt' => 'x']), 'a.zip', 'keine NZB'],
            [$this->rar(self::RAR_PW), 'a.rar', 'Passwort'],
            [$this->rar(self::RAR), 'a.part01.rar', 'Geteilte'],
        ];
        $kaputt = $this->dir . '/k.zip';
        file_put_contents($kaputt, "PK\x03\x04" . random_bytes(200));
        $faelle[] = [$kaputt, 'k.zip', 'beschädigt'];
        foreach ($faelle as [$pfad, $name, $text]) {
            if ($name === 'a.rar') {
                file_put_contents($pfad, base64_decode(self::RAR_PW));
            }
            $grund = null;
            [$zahl, , $lesbar] = app(NzbImport::class)->archive($pfad, $name, null, null, function ($e, $t) use (&$grund) { $grund = $t; });
            $this->assertFalse($lesbar);
            $this->assertSame(1, $zahl[NzbImport::FEHLER]);
            $this->assertStringContainsString($text, (string) $grund);
        }
        $this->assertSame(0, Release::count());
        $this->assertSame([], glob(sys_get_temp_dir() . '/nzb-aus-*'));
    }

    public function test_boese_archive(): void
    {
        // Pfade aus dem Archiv dürfen nie nach draußen führen
        [$dir, $files] = NzbArchive::extract($this->zip(['../../raus.nzb' => $this->nzb('1'), '/etc/x.nzb' => $this->nzb('2')]), 'a.zip', $this->dir);
        $this->assertCount(2, $files);
        foreach ($files as $f) {
            $this->assertStringStartsWith($dir . '/', realpath($f));
        }
        $this->assertFileDoesNotExist(dirname($this->dir) . '/raus.nzb');

        // Zu viel ausgepackt: abbrechen und aufräumen
        foreach ([[$this->zip(['gross.nzb' => str_repeat('0', 5000000)]), 'a.zip', 1000000], [$this->rar(self::RAR), 'a.rar', 100]] as [$pfad, $name, $max]) {
            try {
                NzbArchive::extract($pfad, $name, $this->dir, $max);
                $this->fail('hätte abbrechen müssen');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('zu groß', $e->getMessage());
            }
        }

        // Verknüpfung auf eine Datei des Servers
        try {
            NzbArchive::extract($this->rar(self::RAR_LINK), 'a.rar', $this->dir);
            $this->fail('Verknüpfung angenommen');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('NZB', $e->getMessage());
        }
    }

    public function test_grosse_archive_uebernimmt_der_zeitplan(): void
    {
        $u = $this->uploader();
        $weg = $this->uploader();
        $zip = $this->zip(['Eins.2026.German-X.nzb' => $this->nzb('1'), 'Zwei.2026.German-X.nzb' => $this->nzb('2')]);
        [$zahl, $spaeter] = app(NzbImport::class)->archive($zip, 'a.zip', $u, microtime(true) - 1);
        $this->assertSame([0, 2], [$zahl[NzbImport::NEU], $spaeter]);
        app(NzbImport::class)->archive($this->zip(['Drei.2026.German-X.nzb' => $this->nzb('3')]), 'b.zip', $weg, microtime(true) - 1);
        $weg->forceFill(['uploader_since' => null])->save();
        app(NzbImport::class)->archive($this->zip(['Vier.2026.German-X.nzb' => $this->nzb('4')]), 'c.zip', null, microtime(true) - 1);
        $this->assertSame(0, Release::count());

        $this->artisan('indexer:import-nzb')->expectsOutputToContain('3 neu')->assertSuccessful();
        $this->assertSame(2, Upload::where('user_id', $u->id)->where('counts', true)->count());
        $this->assertSame(0, Upload::where('user_id', $weg->id)->count());
        $this->assertSame([], glob(NzbImport::queue() . '/*/*/*'));
    }

    public function test_archiv_im_import_ordner(): void
    {
        rename($this->zip(['Eins.2026.German-X.nzb' => $this->nzb('1'), 'Kaputt.nzb' => 'x']), "$this->dir/import/sammlung.zip");
        file_put_contents("$this->dir/import/kaputt.zip", "PK\x03\x04xx");
        foreach (['sammlung', 'kaputt'] as $n) {
            touch("$this->dir/import/$n.zip", time() - 60);
        }
        $this->artisan('indexer:import-nzb')->expectsOutputToContain('1 neu, 0 schon vorhanden, 0 von der Blacklist gesperrt, 2 Fehler')->assertSuccessful();
        $this->assertSame([], glob("$this->dir/import/*.zip"));
        $this->assertSame(['Kaputt.nzb', 'kaputt.zip'], array_map('basename', glob("$this->dir/import/fehler/*")));
    }
}
