<?php
namespace App\Http\Controllers;

use App\Models\Media;
use App\Models\Release;
use Illuminate\Http\Request;

/** Startseite nach dem Login: neue Filme, neue Serien, neueste Releases. */
class HomeController extends Controller
{
    public function __invoke(Request $request)
    {
        return view('dashboard', [
            'user' => $request->user(),
            // Für alle User gleich: eine Minute zwischenspeichern. Nur reine Daten (Laravel lehnt Objekte im Cache ab)
            'movies' => Media::hydrate(\Illuminate\Support\Facades\Cache::remember('home.movies.v2', 60, fn () => $this->latest('movie')->map->getAttributes()->all())),
            'shows' => Media::hydrate(\Illuminate\Support\Facades\Cache::remember('home.shows.v2', 60, fn () => $this->latest('tv')->map->getAttributes()->all())),
            'releases' => Release::lite()->visible()->with('media')->orderByDesc('posted_at')->limit(15)->get(),
            'hasMedia' => Media::query()->exists(),
            'zahlen' => self::zahlen(),
        ]);
    }

    /**
     * Kennzahlen für die Startseite. Gezählt wird nur, was User auch finden: vollständig, mit Namen, kein Spam.
     * Angefangene Uploads und Verschleiertes liegen auch in der Tabelle, sind aber keine Releases.
     * Zehn Minuten gespeichert, weil Zählen bei großen Tabellen dauert.
     */
    public static function zahlen(): array
    {
        return (array) \Illuminate\Support\Facades\Cache::remember('home.zahlen.v2', 600, fn () => [
            'gesamt' => Release::visible()->count(),
            'heute' => Release::visible()->where('posted_at', '>=', now()->startOfDay())->count(),
            'gruppen' => \App\Models\Newsgroup::query()->where('active', true)->count(),
            // Als Zeichenkette speichern: der Zwischenspeicher gibt sonst keinen Zeitpunkt zurück
            'letzte' => (string) (Release::visible()->max('posted_at') ?: ''),
        ]);
    }

    /** Filme oder Serien, sortiert nach ihrem neuesten sichtbaren Release. */
    private function latest(string $type)
    {
        return Media::query()
            ->where('type', $type)
            ->whereHas('releases', fn ($q) => $q->visible())
            ->withMax(['releases as last_posted' => fn ($q) => $q->visible()], 'posted_at')
            ->orderByDesc('last_posted')
            ->limit(24)
            ->get();
    }
}
