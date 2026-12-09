<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Release;
use App\Models\ReleaseReport;
use Illuminate\Http\Request;

class ReportAdminController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status') === 'done' ? 'done' : 'open';
        $reports = ReleaseReport::where('status', $status)->with(['release', 'user'])->latest()->paginate(50)->withQueryString();
        // Wie oft wurde jedes Release gemeldet?
        $counts = ReleaseReport::whereIn('release_id', $reports->pluck('release_id'))->where('status', 'open')
            ->selectRaw('release_id, count(*) as n')->groupBy('release_id')->pluck('n', 'release_id');
        // Für das Verschieben: Kategorien nach Hauptkategorie gruppiert (Movies, TV, ...)
        $kategorien = self::kategorienGruppiert();

        return view('admin.reports', compact('reports', 'status', 'counts', 'kategorien'));
    }

    public function act(Request $request, ReleaseReport $report)
    {
        $action = $request->validate(['action' => 'required|in:done,reopen,spam,delete,move'])['action'];
        $rel = $report->release;
        $all = ReleaseReport::where('release_id', $report->release_id);

        if ($action === 'move') {
            return $this->verschiebe($request, $report, $rel, $all);
        }
        $msg = match ($action) {
            'done' => tap('Erledigt.', fn () => $report->update(['status' => 'done'])),
            'reopen' => tap('Wieder offen.', fn () => $report->update(['status' => 'open'])),
            'spam' => tap('Release als Spam markiert, Meldungen erledigt.', function () use ($rel, $all) {
                $rel?->forceFill(['status' => 'spam', 'locked' => true])->save();
                $all->update(['status' => 'done']);
            }),
            'delete' => tap('Release gelöscht, Meldungen erledigt.', function () use ($rel, $all) {
                $rel?->delete();
                $all->update(['status' => 'done']);
            }),
        };
        return back()->with('status', $msg);
    }

    /**
     * Verschiebt ein gemeldetes Release in eine andere Kategorie und erledigt die Meldungen.
     *
     * Dabei wird locked gesetzt. Das ist nötig: beim nächsten eintreffenden Teil des Releases läuft
     * ReleaseBuilder::classify(), und ohne locked würde die automatische Einordnung die Korrektur
     * wieder überschreiben. locked heisst zugleich: das Aufräumen fasst das Release nicht mehr an
     * und die Prüfung setzt den Status nicht mehr um.
     */
    private function verschiebe(Request $request, ReleaseReport $report, ?Release $rel, $all)
    {
        if (!$rel) {
            return back()->with('status', 'Release gibt es nicht mehr.');
        }
        $erlaubt = array_keys((array) config('indexer.categories'));
        $daten = $request->validate([
            'category_id' => ['required', 'integer', \Illuminate\Validation\Rule::in($erlaubt)],
        ]);
        $neu = (int) $daten['category_id'];
        $alt = (int) $rel->category_id;
        if ($neu === $alt) {
            return back()->with('status', 'Release ist bereits in dieser Kategorie.');
        }

        $rel->forceFill(['category_id' => $neu, 'locked' => true])->save();
        $all->update(['status' => 'done']);

        return back()->with('status', sprintf(
            'Verschoben: %s → %s. Das Release ist jetzt festgehalten, die automatische Einordnung ändert es nicht mehr.',
            self::kategorieName($alt),
            self::kategorieName($neu)
        ));
    }

    /** Anzeigename einer Kategorie, z.B. "Movies/SD". */
    public static function kategorieName(int $id): string
    {
        $cats = (array) config('indexer.categories');

        return isset($cats[$id][0]) ? (string) $cats[$id][0] : ('Kategorie '.$id);
    }

    /**
     * Kategorien nach Hauptkategorie gruppiert, für ein Auswahlfeld mit Gruppen.
     *
     * @return array<string, array<int, string>>  Hauptkategorie => [id => Name]
     */
    public static function kategorienGruppiert(): array
    {
        $cats = (array) config('indexer.categories');
        $gruppen = [];
        foreach ($cats as $id => [$name, $parent]) {
            $hauptId = $parent ?? $id;
            $hauptName = $cats[$hauptId][0] ?? $name;
            $gruppen[$hauptName][(int) $id] = (string) $name;
        }
        ksort($gruppen);

        return $gruppen;
    }
}
