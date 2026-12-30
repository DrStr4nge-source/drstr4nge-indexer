<?php
namespace Tests\Feature;

use App\Models\Newsgroup;
use App\Models\Release;
use App\Models\User;
use App\Services\Nzb;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GruppeEntfernenTest extends TestCase
{
    use RefreshDatabase;

    private Newsgroup $g;
    private Release $r;

    protected function setUp(): void
    {
        parent::setUp();
        $this->g = Newsgroup::create(['name' => 'alt.weg', 'active' => true, 'last_article' => 500, 'backfill_ranges' => [[1, 100]]]);
        $this->r = Release::create(['guid' => sha1('x'), 'newsgroup_id' => $this->g->id, 'name' => 'Echter.Film.2026.German.1080p.WEB.h264-GRP',
            'poster' => 'p@x', 'size' => 900 * 1048576, 'completion' => 100, 'category_id' => 2040, 'posted_at' => now(),
            'files' => ['a.rar' => ['total' => 1, 'segs' => [1 => ['id' => 'a@x', 'bytes' => 900 * 1048576]]]]]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_entfernen_behaelt_die_releases(): void
    {
        $this->post(route('admin.groups.remove', $this->g))->assertRedirect()->assertSessionHas('status');

        $this->assertSame(1, Release::visible()->count());
        $this->assertStringContainsString('alt.weg', Nzb::build($this->r->fresh()), 'die NZB braucht den Gruppennamen');
        $g = $this->g->fresh();
        $this->assertTrue($g->removed);
        $this->assertFalse($g->active);
        $this->assertSame(0, $g->backfillOpen());
        $this->get(route('admin.groups'))->assertOk()->assertSee('Entfernte Gruppen')->assertSee('Wieder aufnehmen');
        $this->artisan('indexer:crawl', ['--group' => (string) $g->id, '--head' => true])->expectsOutputToContain('im Admin entfernt')->assertSuccessful();
        $this->artisan('indexer:crawl')->expectsOutputToContain('Keine aktiven Newsgroups')->assertSuccessful();
    }

    public function test_leere_gruppe_verschwindet_ganz(): void
    {
        $leer = Newsgroup::create(['name' => 'alt.leer']);
        $this->post(route('admin.groups.remove', $leer))->assertRedirect();
        $this->assertNull($leer->fresh());
    }

    public function test_wieder_aufnehmen_per_knopf_und_per_neu_eintragen(): void
    {
        $this->post(route('admin.groups.remove', $this->g));
        $this->post(route('admin.groups.restore', $this->g))->assertRedirect();
        $this->assertTrue($this->g->fresh()->active);

        $this->post(route('admin.groups.remove', $this->g));
        $this->post(route('admin.groups.store'), ['name' => 'alt.weg', 'backfill_days' => 5])->assertSessionHasNoErrors();
        $g = $this->g->fresh();
        $this->assertTrue($g->active && !$g->removed);
        $this->assertSame(5, $g->backfill_days);
        $this->assertSame(1, Newsgroup::where('name', 'alt.weg')->count());
        $this->post(route('admin.groups.store'), ['name' => 'alt.weg'])->assertSessionHasErrors('name');
    }

    public function test_endgueltig_loeschen_nur_nach_dem_entfernen(): void
    {
        $this->delete(route('admin.groups.destroy', $this->g))->assertStatus(409);
        $this->assertSame(1, Release::count());
        $this->post(route('admin.groups.remove', $this->g));
        $this->delete(route('admin.groups.destroy', $this->g))->assertRedirect();
        $this->assertSame(0, Release::count());
        $this->assertNull($this->g->fresh());
    }

    public function test_nur_admins(): void
    {
        $this->actingAs(User::factory()->create())->post(route('admin.groups.remove', $this->g))->assertForbidden();
        $this->assertFalse($this->g->fresh()->removed);
    }
}
