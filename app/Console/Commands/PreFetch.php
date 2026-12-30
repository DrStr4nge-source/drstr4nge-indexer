<?php
namespace App\Console\Commands;

use App\Models\Predb;
use App\Models\Release;
use App\Services\Pre\PredbNet;
use App\Services\Pre\PreRss;
use App\Services\Pre\PreStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Holt neue Pres von predb.net und sucht optional Pres für Releases ohne Pre. */
class PreFetch extends Command
{
    protected $signature = 'indexer:pre-fetch {--pages= : höchstens so viele Seiten neueste Einträge} {--lookup= : so viele Releases ohne Pre einzeln nachschlagen}';
    protected $description = 'Pre-Daten von predb.net und RSS-Feeds holen';

    /**
     * Gibt immer SUCCESS zurück, solange nur fremde Seiten klemmen.
     *
     * Pre-Daten holen ist Beiwerk: Dass predb.me oder predb.net gerade nicht antwortet, ist kein
     * Fehlschlag des Befehls. Mit einem Rückgabewert 1 macht der Laravel-Zeitplan daraus alle fünf
     * Minuten eine Ausnahme samt Stapelabzug im Log - und der sagt nichts über die Ursache.
     * Dass eine Quelle hängt, steht als Warnung im Log und im Admin unter "Pre zuletzt geholt".
     */
    public function handle(): int
    {
        $this->rss();
        if (!config('indexer.predb_api.enabled')) {
            $this->info('predb.net ist aus (PREDB_API_ENABLED=false).');
            return self::SUCCESS;
        }
        if ($until = \App\Services\Pre\PredbNet::pausedUntil()) {
            $this->info('predb.net pausiert bis ' . \App\Support\Format::dt(\Illuminate\Support\Carbon::createFromTimestamp($until)) . ' (vorher HTTP 403/429).');
            return self::SUCCESS;
        }
        $pages = max(1, (int) ($this->option('pages') ?: config('indexer.predb_api.pages')));
        $pause = (int) config('indexer.predb_api.pause_ms') * 1000;
        $new = $upd = 0;
        try {
            // Neueste Seiten, bis eine Seite nur Bekanntes enthält
            for ($p = 1; $p <= $pages; $p++) {
                $rows = PredbNet::latest($p);
                if (!$rows) {
                    break;
                }
                $known = Predb::whereIn('title', array_column($rows, 'title'))->count();
                foreach ($rows as $row) {
                    [, $isNew] = PreStore::save($row);
                    $isNew ? $new++ : $upd++;
                }
                if ($known === count($rows)) {
                    break;
                }
                usleep($pause);
            }

            // Einzelne Releases ohne Pre nachschlagen (neueste zuerst)
            $lookup = (int) ($this->option('lookup') ?? config('indexer.predb_api.lookup'));
            if ($lookup > 0) {
                $found = 0;
                $rels = Release::whereNull('pre_id')->where('obfuscated', false)->where('status', 'ok')
                    ->where('created_at', '>=', now()->subDays(30))
                    ->where(fn ($q) => $q->whereNull('pre_checked_at')->orWhere('pre_checked_at', '<', now()->subDays(3)))
                    ->lite()->orderByDesc('id')->limit($lookup)->get();
                foreach ($rels as $rel) {
                    foreach (PredbNet::search($rel->name) as $row) {
                        if (strcasecmp($row['title'], $rel->name) === 0) {
                            [$pre] = PreStore::save($row);
                            $rel->pre_id = $pre->id;
                            $found++;
                            break;
                        }
                    }
                    $rel->pre_checked_at = now();
                    $rel->saveQuietly();
                    usleep($pause);
                }
                $this->info("Nachgeschlagen: {$rels->count()} Releases, $found mit Pre gefunden.");
            }
        } catch (\App\Services\Pre\PredbNetPaused $e) {
            // Einmal ins Log, danach wird bis zum Ende der Pause gar nicht mehr gefragt
            $this->warn($e->getMessage());
            \Illuminate\Support\Facades\Log::warning('Pre holen: ' . $e->getMessage());
            return self::SUCCESS;
        } catch (\RuntimeException $e) {
            $this->warn($e->getMessage());
            \Illuminate\Support\Facades\Log::warning('Pre holen: ' . $e->getMessage());
            $this->info("Bis dahin: $new neu, $upd aktualisiert.");
            return self::SUCCESS;
        }
        Cache::forever('predb_api.last_at', time());
        $this->info("predb.net: $new neu, $upd aktualisiert.");
        return self::SUCCESS;
    }

    /** RSS-Feeds aus PRE_RSS_FEEDS; ein kaputter Feed stoppt die anderen nicht. */
    private function rss(): void
    {
        $einOk = false;
        foreach ((array) config('indexer.pre_rss') as $url) {
            $host = (string) parse_url($url, PHP_URL_HOST) ?: $url;
            if ($bis = Cache::get("pre_rss.pause.$host")) {
                $this->info("$host pausiert bis " . \App\Support\Format::dt(\Illuminate\Support\Carbon::createFromTimestamp($bis)) . ' (vorher nicht erreichbar).');
                continue;
            }
            try {
                $new = 0;
                foreach (PreRss::fetch($url) as $row) {
                    [, $isNew] = PreStore::save($row);
                    $new += $isNew ? 1 : 0;
                }
                Cache::forget("pre_rss.fehler.$host");
                $einOk = true;
                $this->info("$host: $new neu");
            } catch (\Throwable $e) {
                $this->warn($e->getMessage());
                \Illuminate\Support\Facades\Log::warning('Pre-RSS: ' . $e->getMessage());
                // Nach drei Fehlversuchen eine halbe Stunde Ruhe. Sonst wartet der Befehl alle fünf
                // Minuten bis zu einer Minute auf eine tote Seite (20 s Zeitlimit, zwei Versuche)
                // und schreibt dieselbe Zeile ins Log, bis die Platte voll ist.
                $n = (int) Cache::get("pre_rss.fehler.$host") + 1;
                Cache::put("pre_rss.fehler.$host", $n, 3600);
                if ($n >= 3) {
                    Cache::put("pre_rss.pause.$host", time() + 1800, 1800);
                    \Illuminate\Support\Facades\Log::warning("Pre-RSS: $host wird 30 Minuten übersprungen ($n Fehlversuche).");
                }
            }
        }
        // Nur bei Erfolg fortschreiben: sonst stünde im Admin "gerade geholt", obwohl nichts ankam
        if ($einOk) {
            Cache::forever('pre_rss.last_at', time());
        }
    }
}
