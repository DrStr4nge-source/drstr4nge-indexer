<?php
namespace Tests\Feature;

use App\Models\Newsgroup;
use App\Models\Release;
use App\Models\ReleaseReport;
use App\Models\User;
use App\Services\ReleaseBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Gemeldete Releases, die falsch einsortiert wurden, muessen sich im Admin verschieben lassen -
 * und die Korrektur muss halten, wenn spaeter noch Teile des Releases eintreffen.
 */
class MeldungVerschiebenTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $a = User::factory()->create();
        $a->forceFill(['is_admin' => true])->save();
        return $a;
    }

    private function release(array $o = []): Release
    {
        $g = Newsgroup::firstOrCreate(['name' => 'alt.test']);
        return Release::create(array_merge([
            'guid' => sha1(uniqid('', true)), 'newsgroup_id' => $g->id,
            'name' => 'Sex.oder.Liebe.2000.German.AAC.576p.WEB - DL.AVC - Oergel',
            'poster' => 'p', 'size' => 1_600_000_000, 'completion' => 100, 'category_id' => 3010,
            'files' => ['a.rar' => ['total' => 1, 'segs' => [1 => ['id' => 'x@y', 'bytes' => 100]]]],
            'posted_at' => now(),
        ], $o));
    }

    private function meldung(Release $r, User $von): ReleaseReport
    {
        return ReleaseReport::create([
            'release_id' => $r->id, 'user_id' => $von->id,
            'reason' => 'wrong', 'status' => 'open',
        ]);
    }

    public function test_admin_kann_gemeldetes_release_verschieben(): void
    {
        $admin = $this->admin();
        $rel = $this->release();
        $m = $this->meldung($rel, $admin);

        $this->actingAs($admin)
            ->post(route('admin.reports.act', $m), ['action' => 'move', 'category_id' => 2030])
            ->assertRedirect();

        $rel->refresh();
        $this->assertSame(2030, (int) $rel->category_id, 'Release muss in Movies/SD liegen.');
        $this->assertTrue((bool) $rel->locked, 'Verschobene Releases werden festgehalten.');
        $this->assertSame('done', $m->fresh()->status, 'Die Meldung muss erledigt sein.');
    }

    public function test_unbekannte_kategorie_wird_abgelehnt(): void
    {
        $admin = $this->admin();
        $rel = $this->release();
        $m = $this->meldung($rel, $admin);

        $this->actingAs($admin)
            ->post(route('admin.reports.act', $m), ['action' => 'move', 'category_id' => 9999])
            ->assertSessionHasErrors('category_id');

        $this->assertSame(3010, (int) $rel->fresh()->category_id, 'Kategorie darf sich nicht geändert haben.');
    }

    public function test_verschiebung_haelt_wenn_weitere_teile_eintreffen(): void
    {
        // Das ist der eigentliche Punkt: classify() lief frueher auch bei locked und hat die
        // Kategorie beim naechsten Teil des Releases wieder ueberschrieben.
        $rel = $this->release();
        $rel->forceFill(['category_id' => 2030, 'locked' => true])->save();

        (new ReleaseBuilder())->classify($rel);

        $this->assertSame(2030, (int) $rel->category_id,
            'Ein festgehaltenes Release darf nicht automatisch neu einsortiert werden.');
    }

    public function test_ohne_locked_ordnet_classify_weiter_automatisch_ein(): void
    {
        $rel = $this->release(['name' => 'Irgendein.Film.2010.German.1080p.BluRay.x264-GRP']);
        $rel->forceFill(['category_id' => 7000, 'locked' => false])->save();

        (new ReleaseBuilder())->classify($rel);

        $this->assertNotSame(7000, (int) $rel->category_id,
            'Ohne locked muss die automatische Einordnung weiter greifen.');
    }
}
