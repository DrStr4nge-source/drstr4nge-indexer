<?php
namespace Tests\Feature;

use App\Models\Blacklist;
use App\Models\Payment;
use App\Models\Release;
use App\Models\Setting;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class UploaderTest extends TestCase
{
    use RefreshDatabase;

    private const NAME = 'Echter.Film.2026.German.1080p.WEB.h264-GRP';

    protected function tearDown(): void
    {
        Blacklist::flush();
        Setting::flush();
        parent::tearDown();
    }

    private function uploader(array $x = []): User
    {
        $u = User::factory()->create();
        $u->forceFill($x + ['uploader_since' => now()])->save();
        return $u;
    }

    private function datei(string $name, string $id = 'a', int $segmente = 1): UploadedFile
    {
        return UploadedFile::fake()->createWithContent("$name.nzb", '<nzb><file poster="p" date="1798536279" subject="a.rar (1/' . $segmente . ')"><groups><group>a.b.c</group></groups><segments><segment bytes="900000000" number="1">' . $id . '1@x</segment></segments></file></nzb>');
    }

    public function test_upload_ist_sofort_sichtbar_und_zaehlt(): void
    {
        $u = $this->uploader(['uploader_warned_at' => now()]);
        $this->actingAs($u)->post(route('uploads.store'), ['nzb' => [$this->datei(self::NAME), $this->datei('Halb.German.2026-X', 'b', 5)]])
            ->assertRedirect(route('uploads'))->assertSessionHas('status');
        $r = Release::visible()->sole();
        $this->assertSame(self::NAME, $r->name);
        $this->assertSame([true, false], Upload::orderBy('id')->pluck('counts')->all(), 'unvollständige zählen nicht');
        $this->assertNull($u->fresh()->uploader_warned_at);
        $this->get(route('uploads'))->assertOk()->assertSee(self::NAME)->assertSee('Du bleibst Uploader bis');

        // Doppelt zählt nicht noch einmal, und das Aufräumen des Releases löscht den Upload nicht
        $this->post(route('uploads.store'), ['nzb' => [$this->datei('Anders.German.2026-X')]]);
        $this->assertSame(1, Upload::where('counts', true)->count());
        $r->delete();
        $this->assertSame(1, Upload::where('counts', true)->count());
    }

    public function test_blacklist_greift(): void
    {
        Blacklist::create(['type' => 'name_regex', 'pattern' => '^(?!.*(german|deutsch))']);
        Blacklist::flush();
        $this->actingAs($this->uploader())->post(route('uploads.store'), ['nzb' => [$this->datei('Some.Movie.2026.FRENCH.1080p-X')]])
            ->assertSessionHas('status', '0 neu, 0 schon vorhanden, 1 von der Blacklist gesperrt, 0 Fehler.');
        $this->assertSame(0, Release::count());
        $this->assertFalse(Upload::sole()->counts);
        $this->post(route('uploads.store'), ['nzb' => [$this->datei(self::NAME)]]);
        $this->assertSame(1, Release::visible()->count());
    }

    public function test_nur_uploader_kommen_ran(): void
    {
        $this->get(route('uploads'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());
        $this->get(route('uploads'))->assertForbidden();
        $this->post(route('uploads.store'), ['nzb' => [$this->datei(self::NAME)]])->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('uploads'));
        $this->assertSame(0, Release::count());
    }

    public function test_erst_warnen_dann_zurueckstufen(): void
    {
        Mail::fake();
        $start = now()->startOfDay()->setDate(2027, 1, 31);
        $this->travelTo($start);
        $u = $this->uploader();
        $this->assertSame('2027-07-31', $u->uploaderDeadline()->toDateString());

        $this->travelTo($start->copy()->setDate(2027, 7, 1));
        $this->artisan('indexer:uploaders')->expectsOutput('0 gewarnt, 0 zurückgestuft.');
        $this->travelTo($start->copy()->setDate(2027, 7, 17)->addHours(8));
        $this->artisan('indexer:uploaders')->expectsOutput('1 gewarnt, 0 zurückgestuft.');
        $this->actingAs($u->fresh())->get(route('dashboard'))->assertSee('Du hast länger nichts hochgeladen');
        $this->travelTo($start->copy()->setDate(2027, 7, 30));
        $this->artisan('indexer:uploaders')->expectsOutput('0 gewarnt, 0 zurückgestuft.');
        $this->travelTo($start->copy()->setDate(2027, 7, 31)->addHours(8));
        $this->artisan('indexer:uploaders')->expectsOutput('0 gewarnt, 1 zurückgestuft.');
        $this->assertFalse($u->fresh()->isUploader());
        $this->assertFalse($u->fresh()->isVip());
    }

    public function test_frist_einstellbar_und_nie_ohne_hinweis(): void
    {
        Mail::fake();
        $u = $this->uploader(['uploader_since' => now()->subYears(2)]);
        Setting::put('uploader_months', '0');
        $this->artisan('indexer:uploaders')->expectsOutput('Zurückstufung ist aus.');
        $this->assertNull($u->uploaderDeadline());

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->post(route('admin.settings.update'), ['site_name' => 'X', 'uploader_months' => '3'])->assertSessionHasNoErrors();
        $this->assertSame(3, User::uploaderMonths());
        $this->artisan('indexer:uploaders')->expectsOutput('1 gewarnt, 0 zurückgestuft.');
        $this->artisan('indexer:uploaders')->expectsOutput('0 gewarnt, 0 zurückgestuft.');
        $this->travel(14)->days();
        $this->artisan('indexer:uploaders')->expectsOutput('0 gewarnt, 1 zurückgestuft.');
    }

    public function test_vip_als_uploader_und_gekauftes_vip(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $u = User::factory()->create();
        $this->actingAs($admin)->post(route('admin.users.update', $u), ['action' => 'make_uploader'])->assertRedirect();
        $u->refresh();
        $this->assertTrue($u->isVip());
        $this->get(route('admin.users', ['rolle' => 'uploader']))->assertOk()->assertSee($u->email)->assertDontSee($admin->email . '</td>', false)->assertSee('letzter nie');
        $this->actingAs($u);
        foreach (['dashboard', 'account', 'vip', 'uploads'] as $seite) {
            $this->get(route($seite))->assertOk();
        }
        $this->get(route('account'))->assertSee('VIP als Uploader');

        // Uploader ohne Ablaufdatum kauft VIP: rechnet ab heute, bleibt nach der Zurückstufung
        Payment::create(['user_id' => $u->id, 'invoice_id' => 'i', 'plan' => '1m', 'amount' => 5, 'currency' => 'EUR'])->markPaid();
        $this->assertTrue($u->fresh()->vip_until->isSameDay(now()->addMonths(1)));
        $this->actingAs($admin)->post(route('admin.users.update', $u), ['action' => 'add_vip', 'days' => 5])->assertRedirect();
        $this->post(route('admin.users.update', $u), ['action' => 'remove_uploader']);
        $this->assertFalse($u->fresh()->isUploader());
        $this->assertTrue($u->fresh()->isVip());
    }
}
