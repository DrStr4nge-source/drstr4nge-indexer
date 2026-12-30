<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_meldet_ehrlich_ob_verschickt_wurde(): void
    {
        User::factory()->create()->forceFill(['is_admin' => true])->save();
        config(['mail.default' => 'log']);
        $this->artisan('indexer:health', ['--test' => true])->expectsOutputToContain('Es wird nichts verschickt')->assertFailed();

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.url' => null]);
        $this->artisan('indexer:health', ['--test' => true])->expectsOutputToContain('Mail nicht verschickt')
            ->doesntExpectOutputToContain('angenommen')->assertFailed();
    }
}
