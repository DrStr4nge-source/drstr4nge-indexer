<?php
namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\RateLimiter;

class UnlockTwoFactor extends Command
{
    protected $signature = 'indexer:2fa-entsperren';
    protected $description = 'Löst die Sperre nach zu vielen falschen Zwei-Faktor-Codes';

    public function handle(): int
    {
        User::where('is_admin', true)->pluck('id')->each(fn ($id) => RateLimiter::clear('2fa-falsch:' . $id));
        $this->info('Sperre gelöst.');
        return self::SUCCESS;
    }
}
