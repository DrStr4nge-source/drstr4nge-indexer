<?php
namespace Tests\Feature;

use App\Models\Newsgroup;
use App\Models\Release;
use App\Models\User;
use App\Services\Nzb;
use App\Services\ReleaseBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class UploadSofortTest extends TestCase
{
    use RefreshDatabase;

    private const NAME = 'Alter.Film.2026.German.1080p.WEB.h264-GRP';
    private const DATUM = 1763900000; // November 2025

    private function hochladen(User $u, string $name, int $bytes = 900000000, int $teile = 1, string $datei = 'a.rar')
    {
        $x = '<nzb><file poster="p" date="' . self::DATUM . '" subject="' . $datei . ' (1/' . $teile . ')"><groups><group>a.b.c</group></groups><segments><segment bytes="' . $bytes . '" number="1">' . sha1($name) . '@x</segment></segments></file></nzb>';
        return $this->actingAs($u)->post(route('uploads.store'), ['nzb' => [UploadedFile::fake()->createWithContent("$name.nzb", $x)]]);
    }

    private function uploader(): User
    {
        $u = User::factory()->create();
        $u->forceFill(['uploader_since' => now()])->save();
        return $u;
    }

    public function test_steht_sofort_ganz_oben(): void
    {
        $g = Newsgroup::create(['name' => 'a.b.c', 'active' => true]);
        for ($i = 0; $i < 20; $i++) {
            Release::create(['guid' => sha1("c$i"), 'newsgroup_id' => $g->id, 'name' => "Vom.Crawler.$i.2026.German-GRP", 'poster' => 'p', 'size' => 900 * 1048576,
                'completion' => 100, 'category_id' => 2040, 'status' => 'ok', 'posted_at' => now()->subMinutes($i + 1), 'files' => []]);
        }
        $u = $this->uploader();
        $this->actingAs($u)->get(route('dashboard'))->assertOk()->assertDontSee(self::NAME)->assertSee('Durchsuche 20 Releases');
        $this->hochladen($u, self::NAME)->assertSessionHas('status', '1 neu, 0 schon vorhanden, 0 von der Blacklist gesperrt, 0 Fehler.');

        $this->get(route('dashboard'))->assertSeeInOrder([self::NAME, 'Vom.Crawler.0.'])->assertSee('Durchsuche 21 Releases');
        $this->get(route('browse'))->assertSeeInOrder([self::NAME, 'Vom.Crawler.0.']);
        foreach (["/api?t=search&apikey=$u->api_key", "/rss?apikey=$u->api_key"] as $url) {
            $this->get($url)->assertOk()->assertSeeInOrder([self::NAME, 'Vom.Crawler.0.'], false);
        }
        // Das echte Datum bleibt in der NZB
        $r = Release::where('name', self::NAME)->sole();
        $this->assertStringContainsString('date="' . self::DATUM . '"', Nzb::build($r));
    }

    public function test_mindestgroesse_gilt_nicht(): void
    {
        $this->hochladen($this->uploader(), 'Kleiner.Film.2026.German.1080p-GRP', 5000000);
        $this->hochladen($this->uploader(), 'Das.Passwort.2026.German.1080p-GRP');
        $this->assertSame(2, Release::visible()->count());
        $this->travel(2)->days();
        $this->artisan('indexer:recategorize')->assertSuccessful();
        $this->artisan('indexer:cleanup')->assertSuccessful();
        $this->assertSame(2, Release::visible()->count());
    }

    public function test_was_nicht_zu_sehen_waere_wird_abgelehnt(): void
    {
        $u = $this->uploader();
        $this->hochladen($u, '26e2e7e127d5bf17866b9e82bcbf960b')->assertSessionHas('status', '0 neu, 0 schon vorhanden, 0 von der Blacklist gesperrt, 1 Fehler.');
        $this->hochladen($u, 'Halber.Film.2026.German-GRP', 900000000, 5);
        $this->hochladen($u, 'Virus.Film.2026.German-GRP', 900000000, 1, 'setup.exe');
        $this->assertSame(0, Release::count());
        $this->get(route('uploads'))->assertSee('Kein lesbarer Name')->assertSee('unvollständig: 20 %')->assertSee('nur ausführbare Dateien');
    }
}
