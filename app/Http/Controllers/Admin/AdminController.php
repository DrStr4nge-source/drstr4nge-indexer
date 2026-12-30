<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Blacklist;
use App\Models\Download;
use App\Models\Newsgroup;
use App\Models\Payment;
use App\Models\Release;
use App\Models\User;
use App\Support\SystemStats;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function index()
    {
        return view('admin.index', [
            'users' => \App\Support\Stats::remember('users', fn () => User::count(), 60),
            'vips' => User::where('vip_until', '>', now())->orWhereNotNull('uploader_since')->count(),
            'releases' => \App\Support\Stats::remember('releases_visible', fn () => Release::visible()->count()),
            'groups' => Newsgroup::where('active', true)->count(),
            'grabs' => \App\Support\Stats::remember('grabs', fn () => Download::where('created_at', '>=', now()->startOfDay())->count(), 60),
            'income' => Payment::where('status', 'paid')->sum('amount'),
            'system' => SystemStats::collect(base_path()),
            'problems' => \Illuminate\Support\Facades\Cache::get('health.problems', []),
            'ops' => [
                'backup' => \Illuminate\Support\Facades\Cache::get('backup.last_at'),
                'backupError' => \Illuminate\Support\Facades\Cache::get('backup.error'),
                'crawl' => \Illuminate\Support\Facades\Cache::get('schedule.last.crawl'),
                'running' => count(\App\Support\CrawlLock::running(Newsgroup::pluck('id'))),
                'irc' => \Illuminate\Support\Facades\Cache::get('pre_irc.connected_at'),
                'pres' => \App\Support\Stats::remember('pres_today', fn () => \App\Models\Predb::where('predate', '>=', now()->startOfDay())->count(), 120),
                'reports' => \App\Models\ReleaseReport::where('status', 'open')->count(),
            ],
            'no2fa' => !request()->user()->hasTwoFactor(),
        ]);
    }

    /** Nur die Server-Kacheln, für die automatische Aktualisierung */
    public function system()
    {
        return view('admin._system', ['system' => SystemStats::collect(base_path())]);
    }

    public function users(Request $request)
    {
        $users = User::when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('email', 'like', "%$s%")->orWhere('name', 'like', "%$s%")))
            ->when($request->query('rolle') === 'uploader', fn ($q) => $q->whereNotNull('uploader_since'))
            ->withCount(['uploads as uploads_ok' => fn ($q) => $q->where('counts', true)])
            ->withMax(['uploads as uploads_last' => fn ($q) => $q->where('counts', true)], 'created_at')
            ->orderByDesc('id')->paginate(50)->withQueryString();
        return view('admin.users', compact('users'));
    }

    public function updateUser(Request $request, User $user)
    {
        $data = $request->validate([
            'action' => 'required|in:add_vip,remove_vip,ban,unban,make_admin,remove_admin,make_uploader,remove_uploader',
            'days' => 'nullable|integer|min:1|max:3650',
        ]);
        $days = (int) ($data['days'] ?? 30); // Formularwerte kommen als Text, Carbon 3 verlangt eine Zahl
        // Sich selbst sperren/entsperren oder die eigenen Admin-Rechte entfernen geht nicht
        if ($user->id === $request->user()->id && in_array($data['action'], ['ban', 'unban', 'remove_admin'], true)) {
            return back()->with('status', 'Das geht nicht beim eigenen Account.');
        }
        match ($data['action']) {
            'add_vip' => $user->forceFill(['vip_until' => ($user->hasPaidVip() ? $user->vip_until : now())->copy()->addDays($days)])->save(),
            'remove_vip' => $user->forceFill(['vip_until' => null])->save(),
            'ban' => $user->forceFill(['is_banned' => true])->save(),
            'unban' => $user->forceFill(['is_banned' => false])->save(),
            'make_admin' => $user->forceFill(['is_admin' => true])->save(),
            'remove_admin' => $user->forceFill(['is_admin' => false])->save(),
            'make_uploader' => $user->makeUploader(),
            'remove_uploader' => $user->forceFill(['uploader_since' => null, 'uploader_warned_at' => null])->save(),
        };
        return back();
    }

    /** Konto endgültig löschen (mit allem, was daran hängt: Downloads, Merkliste, Zahlungen, Meldungen). */
    public function deleteUser(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            return back()->with('status', 'Den eigenen Account kannst du nicht löschen.');
        }
        if ($user->is_admin && User::where('is_admin', true)->count() <= 1) {
            return back()->with('status', 'Das ist der letzte Admin, der bleibt.');
        }
        $name = $user->email;
        $user->delete();
        \Illuminate\Support\Facades\Log::info('Admin hat Konto gelöscht', ['admin' => $request->user()->email, 'konto' => $name]);

        return back()->with('status', 'Konto ' . $name . ' gelöscht.');
    }

    public function groups()
    {
        // Release-Zahl je Gruppe kostet bei Millionen Releases Zeit: 5 Minuten zwischenspeichern
        $counts = \App\Support\Stats::remember('group_counts_visible', fn () => Release::visible()->selectRaw('newsgroup_id, count(*) as n')->groupBy('newsgroup_id')->pluck('n', 'newsgroup_id')->all());
        $groups = Newsgroup::orderBy('name')->get()->each(fn ($g) => $g->releases_count = $counts[$g->id] ?? 0);
        [$removed, $groups] = $groups->partition('removed');
        return view('admin.groups', ['groups' => $groups, 'removed' => $removed, 'defaultDays' => (int) config('indexer.backfill_days')]);
    }

    public function storeGroup(Request $request)
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        // Früher entfernte Gruppe: wieder aufnehmen, ihre Releases hängen noch daran
        $old = Newsgroup::where('name', $request->input('name'))->where('removed', true)->first();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9][A-Za-z0-9.+_\-]*$/', \Illuminate\Validation\Rule::unique('newsgroups', 'name')->ignore($old?->id)],
            'backfill_days' => 'nullable|integer|min:0|max:5000',
        ], ['name.regex' => 'Nur ein Gruppenname wie alt.binaries.example (Buchstaben, Ziffern, . + _ -), ohne Leerzeichen oder Zeilenumbruch.']);
        if ($old) {
            if (($data['backfill_days'] ?? null) !== null) {
                $old->update(['backfill_days' => (int) $data['backfill_days']]);
            }
            return $this->restoreGroup($old);
        }
        Newsgroup::create(['name' => $data['name'], 'backfill_days' => self::days($data['backfill_days'] ?? null)]);
        return back();
    }

    /** Leeres Feld = kein eigener Wert (null), sonst Zahl */
    private static function days(mixed $v): ?int
    {
        return $v === null || trim((string) $v) === '' ? null : (int) $v;
    }

    /** Eigene Backfill-Tage einer Gruppe (leer = allgemeiner Wert). Gilt beim ersten Crawl bzw. nach "Neu einlesen". */
    public function backfillGroup(Request $request, Newsgroup $group)
    {
        $data = $request->validate(['backfill_days' => 'nullable|integer|min:0|max:5000']);
        $group->update(['backfill_days' => self::days($data['backfill_days'] ?? null)]);
        $days = $group->backfillDays();
        return back()->with('status', "{$group->name}: Backfill " . ($days > 0 ? "$days Tage" : 'nach Anzahl (' . number_format((int) config('indexer.backfill'), 0, ',', '.') . ' Artikel)')
            . ($group->backfill_days === null ? ' (allgemeiner Wert)' : '') . '. Gilt beim nächsten "Neu einlesen".');
    }

    /** Ausnahme von "Verschleierte Releases nicht speichern" für eine einzelne Gruppe an- oder abschalten. */
    public function obfuscatedGroup(Newsgroup $group)
    {
        $group->update(['keep_obfuscated' => !$group->keep_obfuscated]);
        return back()->with('status', $group->name . ': verschleierte Releases werden ' . ($group->keep_obfuscated
            ? 'jetzt gespeichert und geprüft. Was nach der Prüfung keinen Namen hat, räumt das Aufräumen wieder weg.'
            : 'wieder übersprungen.'));
    }

    public function toggleGroup(Newsgroup $group)
    {
        abort_if($group->removed, 409);
        $group->update(['active' => !$group->active]);
        return back();
    }

    /** Beim nächsten Crawl die neuesten INDEXER_BACKFILL Artikel noch einmal lesen (z.B. nach einem Parser-Update). */
    public function resetGroup(Newsgroup $group)
    {
        $group->update(['last_article' => 0, 'backfill_ranges' => null, 'backfill_claims' => null]);
        return back()->with('status', "{$group->name} wird beim nächsten Crawl neu eingelesen.");
    }

    /** Gruppe aus dem Crawler nehmen, Releases behalten. Bleiben suchbar und ladbar. */
    public function removeGroup(Newsgroup $group)
    {
        if (!$group->releases()->exists()) {
            $group->delete();
            return back()->with('status', "{$group->name} entfernt.");
        }
        // last_article = 0 beendet auch einen gerade laufenden Crawl dieser Gruppe
        $group->update(['removed' => true, 'active' => false, 'last_article' => 0, 'backfill_ranges' => null, 'backfill_claims' => null]);
        return back()->with('status', "{$group->name} entfernt. Die Releases bleiben erhalten.");
    }

    /** Entfernte Gruppe wieder aufnehmen: startet wie eine neue, vorhandene Releases werden weitergeführt. */
    public function restoreGroup(Newsgroup $group)
    {
        $group->update(['removed' => false, 'active' => true, 'last_article' => 0, 'backfill_ranges' => null, 'backfill_claims' => null]);
        return back()->with('status', "{$group->name} ist wieder aktiv und wird beim nächsten Crawl eingelesen.");
    }

    /** Endgültig: Gruppe samt aller Releases. Nur für vorher entfernte Gruppen, damit ein Fehlklick nichts kostet. */
    public function destroyGroup(Newsgroup $group)
    {
        abort_unless($group->removed, 409, 'Die Gruppe zuerst entfernen.');
        $group->releases()->select('id')->chunkById(1000, fn ($c) => \App\Services\Search\ReleaseIndex::remove($c->pluck('id')->all()));
        $group->delete();
        return back()->with('status', "{$group->name} und alle ihre Releases gelöscht.");
    }

    public function payments()
    {
        return view('admin.payments', ['payments' => Payment::with('user')->orderByDesc('id')->paginate(50)]);
    }
    /** Gemeinsame Filter für Liste und Mehrfach-Aktionen. */
    private function releaseQuery(string $filter, ?string $search)
    {
        $q = Release::query();
        match ($filter) {
            'spam' => $q->where('status', 'spam'),
            'passworded' => $q->where('status', 'passworded'),
            'obfuscated' => $q->where('obfuscated', true)->where('completion', '>=', config('indexer.min_completion')),
            'incomplete' => $q->where('completion', '<', config('indexer.min_completion')),
            'all' => null,
            default => $q->where(fn ($w) => $w->whereIn('status', ['spam', 'passworded'])->orWhere('obfuscated', true)),
        };
        if (($search = trim((string) $search)) !== '') {
            $like = '%' . addcslashes($search, '%_') . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('poster', 'like', $like));
        }
        return $q;
    }

    public function releases(Request $request)
    {
        $filter = (string) $request->query('status', 'flagged');
        $search = (string) $request->query('q', '');
        $perPage = in_array((int) $request->query('per_page'), [50, 100, 250], true) ? (int) $request->query('per_page') : 50;
        $releases = $this->releaseQuery($filter, $search)->lite()->with('newsgroup:id,name')
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate($perPage)->withQueryString();
        return view('admin.releases', compact('releases', 'filter', 'search', 'perPage'));
    }

    /** Mehrfach-Aktion: auf ausgewählte Releases, auf eine einzelne Zeile oder auf alle Treffer des Filters. */
    public function releasesBulk(Request $request)
    {
        if ($row = $request->input('row')) {
            // Knopf in einer einzelnen Zeile: "aktion:id"
            [$action, $id] = array_pad(explode(':', (string) $row, 2), 2, null);
            $request->merge(['action' => $action, 'ids' => [$id], 'scope' => 'selected']);
        }
        $data = $request->validate([
            'action' => 'required|in:ok,spam,delete,blacklist',
            'scope' => 'required|in:selected,all',
            'ids' => 'array|required_if:scope,selected',
            'ids.*' => 'integer',
            'status' => 'nullable|string|max:20',
            'q' => 'nullable|string|max:255',
        ], ['ids.required_if' => 'Bitte mindestens ein Release auswählen.']);

        $query = $data['scope'] === 'all'
            ? $this->releaseQuery($data['status'] ?? 'flagged', $data['q'] ?? '')
            : Release::whereIn('id', $data['ids']);

        $count = 0;
        if ($data['action'] === 'blacklist') {
            $posters = (clone $query)->whereNotNull('poster')->distinct()->limit(500)->pluck('poster')->filter();
            foreach ($posters as $poster) {
                Blacklist::firstOrCreate(['type' => 'poster', 'pattern' => mb_substr($poster, 0, 255)]);
            }
            Blacklist::flush();
            // alle Releases dieser Absender als Spam markieren, außer von Hand freigegebene
            $query = Release::whereIn('poster', $posters->all())->where(fn ($w) => $w->where('locked', false)->orWhere('status', '!=', 'ok'));
            $data['action'] = 'spam';
            $msg = $posters->count() . ' Poster gesperrt, ';
        }

        // Einzeln speichern/löschen, damit der Suchindex mitgezogen wird
        (clone $query)->lite()->chunkById(500, function ($chunk) use ($data, &$count) {
            foreach ($chunk as $r) {
                match ($data['action']) {
                    'ok' => $r->forceFill(['status' => 'ok', 'obfuscated' => false, 'locked' => true])->save(),
                    'spam' => $r->forceFill(['status' => 'spam', 'locked' => true])->save(),
                    'delete' => $r->delete(),
                };
                $count++;
            }
        });

        $label = ['ok' => 'freigegeben', 'spam' => 'als Spam markiert', 'delete' => 'gelöscht'][$data['action']];
        return back()->with('status', ($msg ?? '') . "$count Releases $label.");
    }

    /**
     * Wendet alle Blacklist-Regeln auf die schon vorhandenen Releases an.
     * Läuft in Häppchen: höchstens 5000 Treffer und 25 Sekunden je Klick, damit nichts in eine Zeitüberschreitung läuft.
     * Gesperrte Releases (eine Admin-Entscheidung) bleiben unberührt.
     */
    public function applyBlacklist(Request $request)
    {
        $data = $request->validate(['action' => 'required|in:spam,delete']);
        if (!Blacklist::count()) {
            return back()->with('status', 'Keine Regeln vorhanden.');
        }
        Blacklist::flush();
        $ende = microtime(true) + 25;
        $max = 5000;
        $count = 0;
        $rest = false;

        Release::lite()->where('locked', false)
            ->when($data['action'] === 'spam', fn ($q) => $q->where('status', '!=', 'spam'))
            ->chunkById(500, function ($chunk) use (&$count, &$rest, $data, $ende, $max) {
                foreach ($chunk as $r) {
                    // Gleiche Prüfung wie beim Crawlen: bei verschleierten Namen zählt nur der Poster
                    if (!Blacklist::matches($r->poster, $r->obfuscated ? null : $r->name)) {
                        continue;
                    }
                    // Nicht sperren: Die Regel selbst ist die Entscheidung. So greift ein späteres "Löschen" auch hier.
                    $data['action'] === 'spam'
                        ? $r->forceFill(['status' => 'spam'])->save()
                        : $r->delete();
                    if (++$count >= $max) {
                        $rest = true;
                        return false;
                    }
                }
                if (microtime(true) > $ende) {
                    $rest = true;
                    return false;
                }
            });

        $label = $data['action'] === 'spam' ? 'als Spam markiert' : 'gelöscht';
        return back()->with('status', "$count Releases $label." . ($rest ? ' Es sind noch weitere da: noch einmal anwenden.' : ''));
    }

    public function blacklist()
    {
        return view('admin.blacklist', ['rules' => Blacklist::orderByDesc('id')->get()]);
    }

    public function storeBlacklist(Request $request)
    {
        $data = $request->validate(['type' => 'required|in:poster,name_regex', 'pattern' => 'required|string|max:255']);
        if ($data['type'] === 'name_regex' && !Blacklist::validRegex($data['pattern'])) {
            return back()->withErrors(['pattern' => 'Ungültiger regulärer Ausdruck.']);
        }
        Blacklist::create($data);
        Blacklist::flush();
        \Illuminate\Support\Facades\Cache::forever('blacklist.changed', time()); // Zeitplan prüft vorhandene Releases neu
        return back()->with('status', 'Regel gespeichert. Vorhandene Releases werden in den nächsten 10 Minuten neu geprüft.');
    }

    public function destroyBlacklist(Blacklist $rule)
    {
        $rule->delete();
        Blacklist::flush();
        \Illuminate\Support\Facades\Cache::forever('blacklist.changed', time());
        return back()->with('status', 'Regel gelöscht. Vorhandene Releases werden in den nächsten 10 Minuten neu geprüft.');
    }
}
