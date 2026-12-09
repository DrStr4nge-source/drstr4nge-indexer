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
     * Kennzahlen für die Startseite. Zehn Minuten gespeichert, weil "wie viele Releases"
     * bei Millionen Zeilen teuer ist: die Gesamtzahl kommt als Schätzung aus der Tabellenstatistik.
     */
    public static function zahlen(): array
    {
        return (array) \Illuminate\Support\Facades\Cache::remember('home.zahlen.v1', 600, function () {
            $gesamt = 0;
            try {
                $db = \Illuminate\Support\Facades\DB::connection()->getDatabaseName();
                $row = \Illuminate\Support\Facades\DB::selectOne(
                    'select table_rows as n from information_schema.tables where table_schema = ? and table_name = ?',
                    [$db, (new Release())->getTable()]
                );
                $gesamt = (int) ($row->n ?? 0);
            } catch (\Throwable) {
                // z. B. SQLite: dann lieber zählen
            }
            if ($gesamt <= 0) {
                $gesamt = Release::query()->count();
            }

            return [
                'gesamt' => $gesamt,
                'heute' => Release::query()->where('posted_at', '>=', now()->startOfDay())->count(),
                'gruppen' => \App\Models\Newsgroup::query()->where('active', true)->count(),
                // Als Zeichenkette speichern: der Zwischenspeicher gibt sonst keinen Zeitpunkt zurück
                'letzte' => (string) (Release::query()->max('posted_at') ?: ''),
            ];
        });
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
