<?php
namespace Tests\Feature;

use App\Models\User;
use App\Services\NzbImport;
use App\Support\SafeEmail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class SicherheitTest extends TestCase
{
    use RefreshDatabase;

    private const BOESE = "\"');alert(1);//\"@boese.example";

    private function admin(bool $zweiFaktor = false): User
    {
        $u = User::factory()->create();
        $u->forceFill(['is_admin' => true] + ($zweiFaktor ? ['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()] : []))->save();
        return $u;
    }

    public function test_keine_adressen_mit_eingeschleustem_code(): void
    {
        foreach ([self::BOESE, "\"a\r\nrcpt to:<x@y.z>\"@b.example", 'a<b>@c.example', "'+alert`1`+'@b.example", "\"'+alert(1)+'\"@b.example", 'a b@c.example', "a@b.example\nBcc: x@y.z"] as $m) {
            $this->assertFalse(SafeEmail::ok($m), $m);
        }
        foreach (["o'brien@web.example", 'vor.nach+tag@sub.domain.example', 'müller@bücher.example'] as $m) {
            $this->assertTrue(SafeEmail::ok($m), $m);
        }
        $this->post('/register', ['name' => 'x', 'email' => self::BOESE, 'password' => 'Geheim-12345', 'password_confirmation' => 'Geheim-12345'])->assertSessionHasErrors('email');
        $this->assertSame(0, User::count());
    }

    public function test_adresse_wird_im_admin_nicht_zu_code(): void
    {
        // Konten von früher können so eine Adresse schon haben
        User::factory()->create(['email' => self::BOESE]);
        $html = $this->actingAs($this->admin())->get(route('admin.users'))->assertOk()->getContent();
        preg_match_all('/onsubmit="([^"]*)"/', $html, $m);
        $js = implode("\n", array_map(fn ($x) => html_entity_decode($x, ENT_QUOTES | ENT_HTML5), $m[1]));
        $this->assertStringContainsString('boese.example', $js);
        $this->assertStringNotContainsString("');alert(1)", $js);
    }

    public function test_rueckfrage_beim_loeschen_auch_mit_apostroph(): void
    {
        // Ein Apostroph zerbrach die Rückfrage: das Konto war ohne Nachfrage weg
        User::factory()->create(['email' => "o'brien@web.example"]);
        $html = $this->actingAs($this->admin())->get(route('admin.users'))->assertOk()->getContent();
        preg_match('/onsubmit="(return confirm\([^"]*brien[^"]*)"/', $html, $m);
        $js = html_entity_decode($m[1] ?? '', ENT_QUOTES | ENT_HTML5);
        $this->assertMatchesRegularExpression("/^return confirm\('[^']*brien@web\.example[^']*'\)$/", $js);
    }

    public function test_passwort_vergessen_verraet_keine_konten_und_ist_gebremst(): void
    {
        Notification::fake();
        $u = User::factory()->create();
        $da = $this->from('/forgot-password')->post('/forgot-password', ['email' => $u->email]);
        $weg = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'gibtsnicht@example.com']);
        foreach ([$da, $weg] as $r) {
            $r->assertRedirect('/forgot-password')->assertSessionHasNoErrors()->assertSessionHas('status', 'sent');
        }
        Notification::assertSentToTimes($u, ResetPassword::class, 1);
        for ($i = 0; $i < 3; $i++) {
            $this->post('/forgot-password', ['email' => "a$i@example.com"])->assertRedirect();
        }
        $this->post('/forgot-password', ['email' => 'b@example.com'])->assertStatus(429);
    }

    public function test_zweiter_trick_mit_fremder_domain(): void
    {
        Notification::fake();
        config(['app.url' => 'https://indexer.example']);
        $u = User::factory()->create();
        $this->withHeaders(['X-Forwarded-Host' => 'angreifer.example'])->post('/forgot-password', ['email' => $u->email]);
        Notification::assertSentTo($u, ResetPassword::class, fn ($n) => str_starts_with($n->toMail($u)->actionUrl, 'https://indexer.example/'));
        $this->withHeaders(['X-Forwarded-Host' => 'angreifer.example'])->get('/login')->assertDontSee('angreifer');
    }

    public function test_neue_email_nur_mit_passwort(): void
    {
        $u = User::factory()->create(['password' => Hash::make('richtig-123')]);
        $alt = $u->email;
        $this->actingAs($u)->patch('/profile', ['name' => 'Neu', 'email' => 'neu@example.com'])->assertSessionHasErrors('email_password');
        $this->patch('/profile', ['name' => 'Neu', 'email' => 'neu@example.com', 'current_password' => 'falsch'])->assertSessionHasErrors('email_password');
        $this->assertSame($alt, $u->fresh()->email);
        $this->patch('/profile', ['name' => 'Nur Name', 'email' => $alt])->assertSessionHasNoErrors();
        $this->assertSame('Nur Name', $u->fresh()->name);
        $this->patch('/profile', ['name' => 'Neu', 'email' => 'neu@example.com', 'current_password' => 'richtig-123'])->assertSessionHasNoErrors();
        $this->assertSame('neu@example.com', $u->fresh()->email);
    }

    public function test_neues_passwort_beendet_andere_sitzungen(): void
    {
        $u = User::factory()->create(['password' => Hash::make('richtig-123')]);
        $this->post('/login', ['email' => $u->email, 'password' => 'richtig-123'])->assertRedirect();
        $this->get('/konto')->assertOk();
        // Auf einem anderen Gerät wird das Passwort geändert
        $u->forceFill(['password' => Hash::make('neu-456789')])->save();
        Auth::forgetGuards();
        $this->get('/konto')->assertRedirect();
        $this->assertGuest();

        // Wer es selbst ändert, bleibt angemeldet
        $this->post('/login', ['email' => $u->email, 'password' => 'neu-456789']);
        $this->put('/password', ['current_password' => 'neu-456789', 'password' => 'Noch-neuer-9', 'password_confirmation' => 'Noch-neuer-9'])->assertSessionHasNoErrors();
        Auth::forgetGuards();
        $this->get('/konto')->assertOk();
    }

    public function test_admin_konto_nur_mit_zweitem_faktor_aenderbar(): void
    {
        $a = $this->admin(true);
        $this->actingAs($a);
        $this->put('/password', ['current_password' => 'password', 'password' => 'Ganz-neu-123', 'password_confirmation' => 'Ganz-neu-123'])->assertRedirect(route('admin.2fa.challenge'));
        $this->delete('/profile', ['password' => 'password'])->assertRedirect(route('admin.2fa.challenge'));
        $this->assertTrue(Hash::check('password', $a->fresh()->password));
        $this->withSession(['2fa_passed' => $a->id])->put('/password', ['current_password' => 'password', 'password' => 'Ganz-neu-123', 'password_confirmation' => 'Ganz-neu-123'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Ganz-neu-123', $a->fresh()->password));
    }

    public function test_zwei_faktor_laesst_sich_nicht_durchprobieren(): void
    {
        $a = $this->admin(true);
        for ($i = 0; $i < 20; $i++) {
            RateLimiter::hit('2fa-falsch:' . $a->id, 86400);
        }
        $this->actingAs($a)->post(route('admin.2fa.challenge.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertStringContainsString('Zu viele falsche Codes', session('errors')->first('code'));
        $this->artisan('indexer:2fa-entsperren')->assertSuccessful();
        $this->assertSame(0, RateLimiter::attempts('2fa-falsch:' . $a->id));
    }

    public function test_schutz_angaben_und_endlose_suche(): void
    {
        $this->get('/login')->assertHeader('Referrer-Policy', 'same-origin')->assertHeader('Content-Security-Policy');
        $this->actingAs(User::factory()->create())->get('/browse?q=' . str_repeat('ab+', 1500) . '&page=99999999')->assertOk();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->get('/browse?q=' . str_repeat('ab+', 1500))->assertOk();
        $max = max(array_map(fn ($q) => substr_count($q['query'], 'like'), \Illuminate\Support\Facades\DB::getQueryLog()));
        $this->assertLessThanOrEqual(16, $max);
    }

    public function test_nzb_mit_zu_vielen_artikeln(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'nzb');
        file_put_contents($f, '<nzb><file subject="a.rar"><groups><group>a.b</group></groups><segments>' . str_repeat('<segment number="1">abc</segment>', 400001) . '</segments></file></nzb>');
        try {
            NzbImport::read($f);
            $this->fail('angenommen');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('zu viele Artikel', $e->getMessage());
        } finally {
            unlink($f);
        }
    }
}
