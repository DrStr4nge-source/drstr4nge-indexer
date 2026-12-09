<?php
namespace App\Console\Commands;

use App\Models\Newsgroup;
use App\Services\Backfill;
use App\Services\Nntp;
use App\Services\NntpConnectionLost;
use App\Services\ReleaseBuilder;
use App\Support\BackfillPlan;
use App\Support\CrawlLock;
use App\Support\ProcessPool;
use Illuminate\Console\Command;

class CrawlGroups extends Command
{
    protected $signature = 'indexer:crawl
        {--batch=20000 : Artikel pro Abruf}
        {--group= : Nur diese Gruppe (ID oder Name)}
        {--connections= : Gleichzeitige Verbindungen (Standard: NNTP_CONNECTIONS)}
        {--helper : Nur Rückstand nachholen, zusätzlich zum Hauptprozess der Gruppe (startet der Crawl selbst)}
        {--minutes= : So lange je Gruppe alte Artikel nachholen (Standard: INDEXER_CRAWL_MINUTES, 0 = ohne Grenze)}
        {--unlock : hängende Sperren eines abgestürzten Crawls lösen und beenden}';
    protected $description = 'Holt neue Header aller aktiven Newsgroups und baut Releases (mehrere Gruppen parallel)';

    public function handle(Nntp $nntp, ReleaseBuilder $builder): int
    {
        if ($this->option('unlock')) {
            CrawlLock::forceRelease();
            $this->info('Sperren gelöst. Nur nutzen, wenn wirklich kein Crawl mehr läuft (ps aux | grep indexer:crawl).');
            return self::SUCCESS;
        }
        if ($only = $this->option('group')) {
            $groups = Newsgroup::where('id', ctype_digit((string) $only) ? (int) $only : 0)->orWhere('name', $only)->get();
            if ($groups->isEmpty()) {
                $this->error("Gruppe \"$only\" nicht gefunden.");
                return self::FAILURE;
            }
        } else {
            $groups = Newsgroup::where('active', true)->orderBy('id')->get();
        }
        if ($groups->isEmpty()) {
            $this->info('Keine aktiven Newsgroups. Im Admin-Bereich unter "Newsgroups" eintragen.');
            return self::SUCCESS;
        }

        // Gesamtlauf nur einmal gleichzeitig (Cronjob und Handstart). Einzelne Gruppen sperren sich in crawl() selbst.
        $all = null;
        if (!$only) {
            $all = CrawlLock::all();
            if (!$all) {
                $this->warn('Es läuft schon ein Crawl (z.B. über den Cronjob). Stand: php artisan indexer:status');
                return self::SUCCESS;
            }
        }
        try {
            $connections = max(1, (int) ($this->option('connections') ?: config('indexer.nntp.connections', 1)));
            if (!$only && $connections > 1 && $groups->count() > 1) {
                return $this->parallel($groups->all(), $connections);
            }
            return $this->crawl($nntp, $builder, $groups->all());
        } finally {
            $all?->release();
        }
    }

    /**
     * Jede Gruppe in einem eigenen Prozess mit eigener Verbindung. Bleiben Verbindungen frei,
     * helfen zusätzliche Prozesse beim Nachholen in den Gruppen mit dem größten Rückstand.
     */
    private function parallel(array $groups, int $connections): int
    {
        $base = [PHP_BINARY, base_path('artisan'), 'indexer:crawl', '--batch=' . (int) $this->option('batch'), '--minutes=' . $this->minutes()];
        $jobs = $open = $names = [];
        foreach ($groups as $g) {
            $jobs[$g->name] = [...$base, '--group=' . $g->id];
            $open[$g->id] = $g->backfillOpen();
            $names[$g->id] = $g->name;
        }
        $spare = min($connections - count($groups), (int) config('indexer.crawl_helpers', 8));
        foreach (BackfillPlan::helpers($open, max(0, $spare), max(1, (int) config('indexer.crawl_helpers_per_group', 5))) as $id => $count) {
            for ($i = 1; $i <= $count; $i++) {
                $jobs["{$names[$id]} Helfer $i"] = [...$base, '--group=' . $id, '--helper'];
            }
        }
        $n = min($connections, count($jobs));
        $this->info(sprintf('Crawle %d Gruppen mit %d Verbindungen gleichzeitig%s.', count($groups), $n, count($jobs) > count($groups) ? ' (' . (count($jobs) - count($groups)) . ' Helfer fürs Nachholen)' : ''));
        $codes = ProcessPool::run($jobs, $n, function (string $name, string $line, bool $isError) {
            $isError ? $this->error("[$name] $line") : $this->line("[$name] $line");
        }, base_path());

        $failed = array_keys(array_filter($codes, fn ($c) => $c !== 0));
        if ($failed) {
            $this->error('Fehler bei: ' . implode(', ', $failed));
            return self::FAILURE;
        }
        $this->info('Alle Gruppen fertig.');
        return self::SUCCESS;
    }

    /** Startpunkt beim ersten Crawl einer Gruppe: nach Tagen (eigener Wert der Gruppe oder INDEXER_BACKFILL_DAYS) oder nach Anzahl (INDEXER_BACKFILL). */
    private function firstStart(Nntp $nntp, string $name, int $low, int $high, ?int $groupDays = null): int
    {
        $byCount = max($low, $high - (int) config('indexer.backfill'));
        $days = $groupDays ?? (int) config('indexer.backfill_days');
        if ($days <= 0) {
            return $byCount;
        }
        $probe = function (int $n) use ($nntp, $name, $high): ?array {
            try {
                foreach ($this->retry($nntp, $name, fn () => $nntp->xover($n, min($n + 200, $high))) as $row) {
                    $ts = isset($row[3]) ? strtotime((string) $row[3]) : false;
                    if ($ts) {
                        return [(int) $row[0], $ts];
                    }
                }
            } catch (NntpConnectionLost $e) {
                throw $e; // Server dauerhaft weg: nicht als "keine Artikel" werten, sonst würde ab Gruppenanfang gelesen
            } catch (\RuntimeException $e) {
                // z.B. "keine Artikel in diesem Bereich"
            }
            return null;
        };
        $start = Backfill::findStart($probe, $low, $high, time() - $days * 86400);
        $this->info(sprintf('%s: Backfill %d Tage ab Artikel %s (etwa %s Artikel)', $name, $days,
            number_format($start, 0, ',', '.'), number_format($high - $start + 1, 0, ',', '.')));
        return $start;
    }

    private function crawl(Nntp $nntp, ReleaseBuilder $builder, array $groups): int
    {
        try {
            $nntp->connect();
        } catch (\RuntimeException $e) {
            $this->error('Verbindung fehlgeschlagen: ' . $e->getMessage() . ' (Test: php artisan indexer:test-nntp)');
            \Illuminate\Support\Facades\Log::error('Crawler: Verbindung zum Usenet-Server fehlgeschlagen: ' . $e->getMessage());
            return self::FAILURE;
        }
        $batch = max(1000, (int) $this->option('batch'));
        $helper = (bool) $this->option('helper');
        $ok = true;
        $this->listenForStop();

        foreach ($groups as $g) {
            // Helfer lesen nur Rückstand und laufen neben dem Hauptprozess der Gruppe
            $lock = $helper ? null : CrawlLock::group((int) $g->id);
            if (!$helper && !$lock) {
                $this->warn("{$g->name}: wird gerade schon gelesen, übersprungen");
                continue;
            }
            try {
                $this->crawlGroup($nntp, $builder, $g, $batch, $helper);
            } catch (\RuntimeException $e) {
                // Eine kaputte Gruppe stoppt nicht die anderen
                $this->error("{$g->name}: " . $e->getMessage());
                \Illuminate\Support\Facades\Log::warning("Crawler: {$g->name}: " . $e->getMessage());
                $ok = false;
            } finally {
                if (!$helper) {
                    CrawlLock::done((int) $g->id);
                }
                $lock?->release();
            }
        }
        $nntp->close();
        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /** Minuten, die je Gruppe und Lauf fürs Nachholen alter Artikel bleiben (0 = ohne Grenze) */
    private function minutes(): int
    {
        $m = $this->option('minutes');
        return max(0, (int) ($m !== null && $m !== '' ? $m : config('indexer.crawl_minutes', 8)));
    }

    /** Wird der Prozess beendet (Update, Neustart), hört er nach dem laufenden Block sauber auf. */
    private bool $stop = false;

    private function listenForStop(): void
    {
        if (!function_exists('pcntl_async_signals')) {
            return;
        }
        pcntl_async_signals(true);
        foreach ([SIGTERM, SIGINT, SIGHUP] as $sig) {
            pcntl_signal($sig, function () {
                $this->stop = true;
            });
        }
    }

    /**
     * Liest eine Gruppe: zuerst das Neueste, danach den gemerkten Rückstand (neueste Artikel zuerst).
     * So erscheinen frische Releases sofort, auch wenn eine Gruppe noch Monate nachzuholen hat,
     * und kein Lauf dauert viel länger als die erlaubten Minuten.
     */
    private function crawlGroup(Nntp $nntp, ReleaseBuilder $builder, Newsgroup $g, int $batch, bool $helper = false): void
    {
        $head = max($batch, (int) config('indexer.crawl_head', 200000));
        $minutes = $this->minutes();
        $budget = self::$budgetSeconds ?? ($minutes > 0 ? $minutes * 60 : null);
        $deadline = $budget !== null ? time() + $budget : null;
        $fmt = fn (int $n) => number_format($n, 0, ',', '.');

        [$low, $high] = $this->retry($nntp, null, fn () => $nntp->group($g->name));
        if (!$helper) {
            $wasReset = !($g->last_article > 0);
            if ($wasReset) {
                $g->clearBackfill();
            }
            $start = $wasReset
                ? $this->firstStart($nntp, $g->name, $low, $high, isset($g->backfill_days) ? (int) $g->backfill_days : null)
                : max($g->last_article + 1, $low);

            // Großer Rückstand: nur das Neueste jetzt lesen, den Rest merken und danach nachholen
            if ($high - $start + 1 > $head) {
                $cut = $high - $head;
                $g->pushBackfill($start, $cut);
                $g->last_article = $cut;
                $this->info(sprintf('%s: %s Artikel Rückstand gemerkt, lese zuerst die neuesten %s', $g->name, $fmt($cut - $start + 1), $fmt($head)));
                $start = $cut + 1;
            }

            if ($start > $high) {
                $this->info("{$g->name}: nichts Neues");
            }
            $builder->lookAhead = false;
            while ($start <= $high) {
                $end = min($start + $batch - 1, $high);
                $rows = $this->retry($nntp, $g->name, fn () => $nntp->xover($start, $end));
                $n = $builder->ingest($g, $rows);
                if ($this->resetInAdmin($g)) {
                    return;
                }
                $g->update(['last_article' => $end]);
                CrawlLock::progress((int) $g->id, $g->name, $end, $high);
                $this->info("{$g->name}: $start-$end ($n Releases aktualisiert)");
                $start = $end + 1;
                if ($this->stop) {
                    return;
                }
            }
        }

        // Rollendes Fenster: Der Rückstand reicht nie weiter zurück als die Backfill-Tage der Gruppe.
        // Alles Ältere fällt weg, statt sich für immer anzusammeln.
        // Ohne Tagesangabe gibt es keine Grenze: firstStart() liefert dann "die neuesten
        // INDEXER_BACKFILL Artikel" - eine Anzahl, gemessen am ständig wachsenden $high. Als
        // Untergrenze benutzt hätte das den gemerkten Rückstand nach einem Tag Zuwachs
        // stillschweigend weggeworfen (Millionen Artikel, nie gelesen).
        $grenze = $low;
        $tage = $g->backfillDays();
        if (config('indexer.backfill_rolling') && $tage > 0 && $g->backfillOpen() > 0) {
            $grenze = max($low, $this->firstStart($nntp, $g->name, $low, $high, $tage));
            if ($grenze > $low) {
                $this->info(sprintf('%s: Rückstand beginnt bei Artikel %s (älteres fällt weg)', $g->name, $fmt($grenze)));
            }
        }

        // Rückstand nachholen: jüngstes Stück zuerst, darin blockweise von neu nach alt.
        // Mehrere Prozesse (Hauptprozess und Helfer) holen sich jeweils ein eigenes Stück.
        $key = (string) getmypid();
        $chunk = max($batch, (int) config('indexer.crawl_chunk', 500000));
        $builder->lookAhead = true;
        try {
            while (!$this->stop && ($deadline === null || time() < $deadline)) {
                $piece = $g->claimBackfill($key, $chunk, $grenze, fn (string $pid) => CrawlLock::alive((int) $pid));
                if (!$piece) {
                    break;
                }
                [$lo, $hi] = $piece;
                while ($hi >= $lo) {
                    $from = max($lo, $hi - $batch + 1);
                    $rows = $this->retry($nntp, $g->name, fn () => $nntp->xover($from, $hi));
                    $n = $builder->ingest($g, $rows);
                    $open = $g->progressBackfill($key, $lo, $from - 1);
                    if ($open === null) {
                        $this->info("{$g->name}: im Admin auf neu einlesen gesetzt, startet beim nächsten Crawl neu");
                        return;
                    }
                    if (!$helper) {
                        CrawlLock::progress((int) $g->id, $g->name, $from, $high);
                    }
                    $this->info(sprintf('%s: nachgeholt %d-%d (%d Releases aktualisiert, noch %s Artikel offen)', $g->name, $from, $hi, $n, $fmt($open)));
                    $hi = $from - 1;
                    if ($this->stop || ($deadline !== null && time() >= $deadline)) {
                        break;
                    }
                }
            }
        } finally {
            $builder->lookAhead = false;
            $g->releaseBackfill($key);
        }
    }

    /** Im Admin "Neu einlesen" gedrückt, während diese Gruppe läuft: aufhören, beim nächsten Crawl neu starten */
    private function resetInAdmin(Newsgroup $g): bool
    {
        if ($g->last_article > 0 && (int) Newsgroup::whereKey($g->id)->value('last_article') === 0) {
            $this->info("{$g->name}: im Admin auf neu einlesen gesetzt, startet beim nächsten Crawl neu");
            return true;
        }
        return false;
    }

    /**
     * Führt einen NNTP-Befehl aus. Trennt der Server die Verbindung, wird neu verbunden,
     * die Gruppe neu gewählt und der Befehl wiederholt (bis zu 3 Mal, mit wachsender Pause).
     */
    private function retry(Nntp $nntp, ?string $group, callable $fn): mixed
    {
        for ($try = 1; ; $try++) {
            try {
                return $fn();
            } catch (NntpConnectionLost $e) {
                if ($try > 3) {
                    throw $e;
                }
                $wait = $try * self::$retryPause;
                $this->line(sprintf('%s: %s, verbinde neu in %d s (Versuch %d von 3)', $group ?? 'Server', $e->getMessage(), $wait, $try));
                $nntp->close();
                if ($wait > 0) {
                    sleep($wait);
                }
                try {
                    $nntp->connect();
                    if ($group !== null) {
                        $nntp->group($group);
                    }
                } catch (\RuntimeException $e2) {
                    $this->line(($group ?? 'Server') . ': Neuverbinden fehlgeschlagen: ' . $e2->getMessage());
                }
            }
        }
    }

    /** Sekunden Pause vor dem 1. Neuverbinden (2. Versuch doppelt, 3. dreifach). In Tests 0. */
    public static int $retryPause = 5;

    /** Nur für Tests: Zeit fürs Nachholen in Sekunden statt der Minuten-Einstellung. */
    public static ?int $budgetSeconds = null;
}
