<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FremderDomainnameTest extends TestCase
{
    use RefreshDatabase;

    public function test_link_zum_passwort_zeigt_nie_auf_eine_fremde_seite(): void
    {
        Notification::fake();
        config(['app.url' => 'https://indexer.example']);
        $u = User::factory()->create();
        $this->post('http://angreifer.example/forgot-password', ['email' => $u->email])->assertSessionHasNoErrors();
        Notification::assertSentTo($u, ResetPassword::class, function ($n) use ($u) {
            $url = $n->toMail($u)->actionUrl;
            $this->assertStringStartsWith('https://indexer.example/reset-password/' . $n->token . '?email=', $url);
            return true;
        });
    }

    public function test_bewerbungsmails_auch_nicht(): void
    {
        config(['mail.default' => 'array', 'app.url' => 'https://indexer.example']);
        User::factory()->create()->forceFill(['is_admin' => true])->save();
        $this->actingAs(User::factory()->create())->post('http://angreifer.example/uploader-werden', ['text' => 'Ich lade jede Woche Dokus hoch.']);
        $text = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getTextBody();
        $this->assertStringContainsString('https://indexer.example/admin/bewerbungen', $text);
        $this->assertStringNotContainsString('angreifer', $text);
    }

    public function test_fremde_domain_abweisen_nur_wenn_eingestellt(): void
    {
        $this->get('http://angreifer.example/login')->assertOk();
        config(['indexer.hosts' => 'indexer.example, zweite.example', 'app.url' => 'https://haupt.example']);
        $this->get('http://angreifer.example/login')->assertStatus(400);
        $this->get('http://8.8.8.8/login')->assertStatus(400);
        foreach (['INDEXER.example', 'zweite.example', 'haupt.example', '192.168.1.20', 'localhost'] as $host) {
            $this->get("http://$host/login")->assertOk();
        }
    }
}
