<?php
namespace App\Models;

use App\Support\Brand;
use App\Support\SiteUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Bewerbung eines Mitglieds als Uploader. */
class UploaderApplication extends Model
{
    /** So lange nach einer Ablehnung keine neue Bewerbung */
    public const WAIT_DAYS = 30;

    protected $guarded = [];
    protected $casts = ['decided_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }

    /** Nimmt der Indexer Bewerbungen an? (Admin > Einstellungen, Standard: ja) */
    public static function enabled(): bool
    {
        return Setting::get('uploader_applications', '1') === '1';
    }

    /** Darf sich dieses Mitglied gerade bewerben? */
    public static function allowed(User $u): bool
    {
        if (!self::enabled() || $u->isUploader()) {
            return false;
        }
        $last = self::where('user_id', $u->id)->latest('id')->first();
        return !$last || $last->status === 'accepted'
            || ($last->status === 'rejected' && $last->mayRetryAt()->isPast());
    }

    public function mayRetryAt(): \Illuminate\Support\Carbon
    {
        return ($this->decided_at ?? $this->updated_at)->copy()->addDays(self::WAIT_DAYS);
    }

    /** Entscheiden. Nur einmal: Der zweite Klick (anderer Admin, Zurück-Taste) ändert nichts mehr. */
    public function decide(bool $accept, ?string $answer): bool
    {
        $done = self::whereKey($this->id)->where('status', 'open')
            ->update(['status' => $accept ? 'accepted' : 'rejected', 'answer' => $answer, 'decided_at' => now()]);
        if (!$done) {
            return false;
        }
        if ($accept) {
            $this->user->makeUploader();
        }
        $text = ($accept
            ? "deine Bewerbung wurde angenommen. Du bist jetzt Uploader und hast damit VIP.\n\nHochladen: " . SiteUrl::route('uploads')
            : 'deine Bewerbung als Uploader wurde leider nicht angenommen.') . ($answer ? "\n\nNachricht dazu: $answer" : '');
        self::mail([$this->user->email], 'Deine Uploader-Bewerbung', "Hallo {$this->user->name},\n\n$text");
        return true;
    }

    /** Mail schicken. Klappt das nicht, geht es trotzdem weiter: alles steht auch auf der Seite. */
    public static function mail(array $to, string $subject, string $text): void
    {
        $site = Brand::name();
        try {
            foreach ($to as $adresse) {
                Mail::raw("$text\n\n-- \n$site, " . SiteUrl::to(), fn ($m) => $m->to($adresse)->subject("[$site] $subject"));
            }
        } catch (\Throwable $e) {
            Log::warning('Mail zur Uploader-Bewerbung nicht verschickt: ' . $e->getMessage());
        }
    }
}
