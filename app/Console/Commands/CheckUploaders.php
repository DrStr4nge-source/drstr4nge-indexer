<?php
namespace App\Console\Commands;

use App\Models\User;
use App\Support\Brand;
use App\Support\Format;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Täglich: Uploader ohne neue Uploads erst warnen, dann zum normalen Mitglied machen. */
class CheckUploaders extends Command
{
    protected $signature = 'indexer:uploaders';
    protected $description = 'Stuft Uploader zurück, die zu lange nichts hochgeladen haben (Admin > Einstellungen)';

    /** So lange vorher kommt der Hinweis, und so lange bleibt danach mindestens Zeit */
    public const WARN_DAYS = 14;

    public function handle(): int
    {
        if (User::uploaderMonths() === 0) {
            $this->info('Zurückstufung ist aus.');
            return self::SUCCESS;
        }
        $warned = $demoted = 0;
        foreach (User::whereNotNull('uploader_since')->get() as $u) {
            $ende = $u->uploaderDeadline();
            if (now()->lt($ende->copy()->subDays(self::WARN_DAYS))) {
                continue;
            }
            // Nie ohne Hinweis zurückstufen, auch wenn die Frist im Admin gerade erst verkürzt wurde
            if (!$u->uploader_warned_at) {
                $u->forceFill(['uploader_warned_at' => now()])->save();
                $warned++;
                $am = $ende->max(now()->addDays(self::WARN_DAYS));
                $this->mail($u, 'Dein Uploader-Status läuft bald ab', 'du hast länger nichts hochgeladen. Kommt bis zum '
                    . Format::dt($am, 'd.m.Y') . " kein neues Release von dir, wirst du wieder normales Mitglied.\n\nHochladen: " . route('uploads'));
                continue;
            }
            if ($ende->isPast() && $u->uploader_warned_at->copy()->addDays(self::WARN_DAYS)->lte(now()->addHour())) {
                $u->forceFill(['uploader_since' => null, 'uploader_warned_at' => null])->save();
                $demoted++;
                Log::info("Uploader zurückgestuft (keine Uploads): {$u->email}");
                $this->mail($u, 'Du bist kein Uploader mehr', 'du hast ' . User::uploaderMonths() . ' Monate nichts Neues hochgeladen und bist jetzt wieder normales Mitglied. '
                    . 'Gekauftes VIP bleibt davon unberührt.');
            }
        }
        $this->info("$warned gewarnt, $demoted zurückgestuft.");
        return self::SUCCESS;
    }

    private function mail(User $u, string $subject, string $text): void
    {
        $site = Brand::name();
        try {
            Mail::raw("Hallo {$u->name},\n\n$text\n\n-- \n$site, " . url('/'), fn ($m) => $m->to($u->email)->subject("[$site] $subject"));
        } catch (\Throwable $e) {
            Log::warning('Mail an Uploader nicht verschickt: ' . $e->getMessage()); // der Hinweis steht auch auf der Seite
        }
    }
}
