<?php
namespace Tests\Feature;

use App\Models\Setting;
use App\Models\UploaderApplication as Bewerbung;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BewerbungTest extends TestCase
{
    use RefreshDatabase;

    private const TEXT = 'Ich lade jede Woche deutsche Dokus hoch. <script>x</script>';
    private User $u;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array']);
        $this->u = User::factory()->create();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_admin' => true])->save();
    }

    protected function tearDown(): void
    {
        Setting::flush();
        parent::tearDown();
    }

    private function mails(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress())->all();
    }

    private function bewerben(): void
    {
        $this->actingAs($this->u)->post(route('uploader.apply.store'), ['text' => self::TEXT])->assertRedirect(route('uploader.apply'));
    }

    public function test_bewerben_und_annehmen(): void
    {
        $this->actingAs($this->u)->get(route('vip'))->assertSee('Uploader werden');
        $this->get(route('uploader.apply'))->assertOk()->assertSee('Deine Bewerbung');
        $this->post(route('uploader.apply.store'), ['text' => 'kurz'])->assertSessionHasErrors('text');
        $this->bewerben();
        $this->bewerben(); // offene Bewerbung: keine zweite
        $b = Bewerbung::sole();
        $this->assertSame([$this->admin->email], $this->mails());
        $this->get(route('uploader.apply'))->assertSee('wird geprüft')->assertDontSee('<textarea', false);
        $this->post(route('admin.applications.decide', $b), ['action' => 'accept'])->assertForbidden();

        $this->actingAs($this->admin)->get(route('admin.applications'))->assertOk()->assertSee('deutsche Dokus')->assertDontSee('<script>x</script>', false);
        $this->post(route('admin.applications.decide', $b), ['action' => 'accept', 'answer' => 'Willkommen'])->assertRedirect();
        $this->assertTrue($this->u->fresh()->isUploader());
        $this->assertContains($this->u->email, $this->mails());
        // Zweiter Klick ändert nichts mehr
        $this->post(route('admin.applications.decide', $b), ['action' => 'reject'])->assertSessionHas('status', 'Diese Bewerbung ist schon entschieden.');
        $this->assertSame('accepted', $b->fresh()->status);
        $this->actingAs($this->u->fresh())->get(route('uploader.apply'))->assertRedirect(route('uploads'));
    }

    public function test_ablehnen_mit_pause(): void
    {
        $this->bewerben();
        $this->actingAs($this->admin)->post(route('admin.applications.decide', Bewerbung::sole()), ['action' => 'reject', 'answer' => 'Zu wenig Infos']);
        $this->assertFalse($this->u->fresh()->isUploader());
        $this->actingAs($this->u)->get(route('uploader.apply'))->assertSee('Zu wenig Infos')->assertSee('Neu bewerben kannst du dich ab')->assertDontSee('<textarea', false);
        $this->bewerben();
        $this->assertSame(1, Bewerbung::count());
        $this->travel(31)->days();
        $this->bewerben();
        $this->assertSame(2, Bewerbung::count());
    }

    public function test_abschalten_und_direkt_ernennen(): void
    {
        $this->bewerben();
        $this->actingAs($this->admin)->post(route('admin.users.update', $this->u), ['action' => 'make_uploader']);
        $this->assertSame('accepted', Bewerbung::sole()->status);

        $this->post(route('admin.settings.update'), ['site_name' => 'X'])->assertSessionHasNoErrors();
        $this->assertFalse(Bewerbung::enabled());
        $neu = User::factory()->create();
        $this->actingAs($neu)->get(route('uploader.apply'))->assertNotFound();
        $this->get(route('vip'))->assertOk()->assertDontSee('Uploader werden');
        $this->post(route('uploader.apply.store'), ['text' => self::TEXT]);
        $this->assertSame(1, Bewerbung::count());
    }
}
