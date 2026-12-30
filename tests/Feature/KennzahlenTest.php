<?php
namespace Tests\Feature;

use App\Http\Controllers\HomeController;
use App\Models\Newsgroup;
use App\Models\Release;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KennzahlenTest extends TestCase
{
    use RefreshDatabase;

    public function test_nur_vollstaendige_releases_zaehlen(): void
    {
        $g = Newsgroup::create(['name' => 'a.b.zahl', 'active' => true]);
        $neu = fn (string $n, array $x) => Release::create($x + ['guid' => sha1($n), 'newsgroup_id' => $g->id, 'name' => $n, 'poster' => 'p',
            'size' => 900 * 1048576, 'completion' => 100, 'category_id' => 2040, 'status' => 'ok', 'posted_at' => now(), 'files' => []]);
        $alt = now()->subDays(3)->startOfSecond();
        $neu('Fertig.Film.2026-GRP', ['posted_at' => $alt]);
        $neu('Halber.Film.2026-GRP', ['completion' => 40]);
        $neu('9f8e7d6c5b4a39281706f5e4d3c2b1a0', ['obfuscated' => true]);
        $neu('Spam.Film.2026-GRP', ['status' => 'spam']);

        $z = HomeController::zahlen();
        $this->assertSame([1, 0], [$z['gesamt'], $z['heute']]);
        $this->assertTrue($alt->equalTo($z['letzte']));

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(route('admin.index'))->assertOk()->assertViewHas('releases', 1);
        $this->get(route('admin.groups'))->assertOk()->assertViewHas('groups', fn ($x) => $x->first()->releases_count === 1);
    }
}
