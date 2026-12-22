<?php
namespace Tests\Feature;

use App\Models\Newsgroup;
use App\Models\Release;
use App\Models\Setting;
use App\Models\User;
use App\Services\ReleaseBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Verschleierte Releases nicht speichern" gilt für alle Gruppen - ausser der Admin nimmt eine aus. */
class VerschleierteJeGruppeTest extends TestCase
{
    use RefreshDatabase;

    private function rows(): array
    {
        $row = fn (string $s, string $id) => [1, $s, 'poster@x', 'Thu, 29 Oct 2026 12:00:00 +0000', "<$id>", '', 700000, 100];
        return [
            $row('[1/2] - "9f3a7c1e5b2d4f6a8c0e1b3d5f7a9c2e.part1.rar" yEnc (1/1)', 'v1'),
            $row('[2/2] - "9f3a7c1e5b2d4f6a8c0e1b3d5f7a9c2e.part2.rar" yEnc (1/1)', 'v2'),
            $row('Echter.Film.2026.German.1080p.WEB.h264-GRP [1/1] - "echter.film.rar" yEnc (1/1)', 'e1'),
        ];
    }

    public function test_einstellung_ueberspringt_und_ausnahme_speichert(): void
    {
        config(['indexer.min_size_mb' => []]);
        Setting::put('skip_obfuscated', '1');
        $normal = Newsgroup::create(['name' => 'alt.normal']);
        $ausnahme = Newsgroup::create(['name' => 'alt.ausnahme', 'keep_obfuscated' => true]);

        app(ReleaseBuilder::class)->ingest($normal, $this->rows());
        app(ReleaseBuilder::class)->ingest($ausnahme, $this->rows());

        $this->assertSame(1, Release::where('newsgroup_id', $normal->id)->count(), 'nur das Release mit echtem Namen');
        $this->assertSame(2, Release::where('newsgroup_id', $ausnahme->id)->count(), 'in der Ausnahme-Gruppe auch das verschleierte');
        $this->assertTrue((bool) Release::where('newsgroup_id', $ausnahme->id)->where('obfuscated', true)->exists());
    }

    public function test_admin_schaltet_die_ausnahme_um(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $g = Newsgroup::create(['name' => 'alt.test']);
        $this->assertFalse($g->fresh()->keep_obfuscated);

        $this->actingAs($admin)->post(route('admin.groups.obfuscated', $g))->assertRedirect();
        $this->assertTrue($g->fresh()->keep_obfuscated);
        $this->actingAs($admin)->get(route('admin.groups'))->assertOk()->assertSee('Verschleierte: an');

        $this->actingAs($admin)->post(route('admin.groups.obfuscated', $g))->assertRedirect();
        $this->assertFalse($g->fresh()->keep_obfuscated);

        $this->actingAs(User::factory()->create())->post(route('admin.groups.obfuscated', $g))->assertForbidden();
    }
}
