<?php
namespace App\Console\Commands;

use App\Models\Release;
use App\Services\Classifier;
use App\Services\Nntp;
use App\Services\Par2;
use App\Services\RarInspector;
use App\Services\ReleaseBuilder;
use App\Services\Yenc;
use App\Services\Obfuscation;
use App\Support\FairPick;
use Illuminate\Console\Command;

class InspectReleases extends Command
{
    protected $signature = 'indexer:inspect {--limit= : Releases pro Lauf}';
    protected $description = 'Löst verschleierte Namen per PAR2 auf und erkennt passwortgeschützte RARs';

    public function handle(Nntp $nntp, ReleaseBuilder $builder): int
    {
        $limit = (int) ($this->option('limit') ?: config('indexer.inspect_per_run'));
        // Nur die IDs holen; jedes Release einzeln mit Artikel-Liste laden (spart Speicher bei großen Releases)
        // Erst prüfen, wenn das Release eine Weile keine neuen Teile bekommen hat: frisch hochgeladene Artikel sind beim
        // Provider oft noch nicht überall angekommen (430), und es gibt pro Release nur einen Versuch.
        $delay = max(0, (int) config('indexer.inspect_delay_minutes'));
        // Spam wird nicht geprüft: unsichtbar, ohne Artikel-Liste und wird beim Aufräumen gelöscht.
        // Neueste zuerst: bei Rückstau bekommen die frischen Releases ihren Namen, alte laufen ohnehin aus.
        // Kleine Releases bringen beim PAR2-Lesen und beim PreDB-Abgleich nichts: in verschleierten Gruppen
        // sind das Zehntausende winzige Posts, die sonst die Prüfung der echten Releases verdrängen.
        $minBytes = max(0, (int) config('indexer.inspect_min_mb')) * 1024 * 1024;
        // Reihum aus allen Gruppen: "die neuesten zuerst" allein hiess, dass eine Flut in einer Gruppe alle Plätze belegt.
        $ids = collect(FairPick::ids(Release::where('inspected', false)
            ->worthNaming()
            ->when($minBytes > 0, fn ($q) => $q->where('size', '>=', $minBytes))
            ->where('completion', '>=', config('indexer.min_completion'))
            ->when($delay > 0, fn ($q) => $q->where('updated_at', '<', now()->subMinutes($delay))), $limit));
        if ($ids->isEmpty()) {
            $this->info('Nichts zu prüfen.');
            return self::SUCCESS;
        }

        try {
            $nntp->connect();
        } catch (\RuntimeException $e) {
            // z.B. alle Verbindungen beim Crawlen belegt: beim nächsten Lauf erneut, kein Fehler im Zeitplan
            $this->warn('Keine Verbindung zum Usenet-Server: ' . $e->getMessage());
            \Illuminate\Support\Facades\Log::warning('Prüfen (PAR2/RAR): keine Verbindung: ' . $e->getMessage());
            return self::SUCCESS;
        }
        $done = $skipped = 0;
        foreach ($ids as $id) {
            $rel = Release::find($id);
            if (!$rel || $rel->inspected) {
                continue;
            }
            try {
                $this->inspect($nntp, $rel, $builder);
            } catch (\App\Services\NntpConnectionLost $e) {
                // Verbindung weg: einmal neu verbinden, Release beim nächsten Lauf erneut prüfen
                $this->warn($e->getMessage() . ', verbinde neu');
                try {
                    $nntp->close();
                    $nntp->connect();
                    continue;
                } catch (\RuntimeException $e2) {
                    \Illuminate\Support\Facades\Log::warning('Prüfen (PAR2/RAR): Verbindung verloren: ' . $e2->getMessage());
                    break;
                }
            } catch (\Throwable $e) {
                // Kaputte PAR2/RAR-Daten oder Ähnliches bei genau diesem Release: überspringen statt alles abzubrechen
                $skipped++;
                \Illuminate\Support\Facades\Log::warning(sprintf('Prüfen: Release %d "%s" übersprungen: %s', $rel->id, mb_substr((string) $rel->name, 0, 80), mb_substr($e->getMessage(), 0, 200)));
            }
            $rel->inspected = true;
            try {
                $rel->save();
                $done++;
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Prüfen: Release {$rel->id} nicht gespeichert: " . mb_substr($e->getMessage(), 0, 200));
                Release::whereKey($rel->id)->update(['inspected' => true]); // nicht endlos erneut versuchen
            }
        }
        $nntp->close();
        $this->info("$done Releases geprüft" . ($skipped ? ", $skipped übersprungen (siehe Log)" : '') . '.');
        return self::SUCCESS;
    }

    private function inspect(Nntp $nntp, Release $rel, ReleaseBuilder $builder): void
    {
        $files = $rel->files;
        $names = array_keys($files);

        // 0) Post ohne jede Betreff-Information: einen Artikel laden und aus dem yEnc-Kopf Name und Größe holen
        if ($rel->obfuscated && self::looksBlind($files) && $this->resolveBlind($nntp, $rel)) {
            $files = $rel->files;
            $names = array_keys($files);
        }

        // 1) Echten Namen aus der PAR2-Indexdatei lesen
        if ($rel->obfuscated) {
            $par = $this->pick($files, '/\.par2$/i', '/\.vol\d+\+\d+\.par2$/i');
            $bin = $par ? $this->firstSegment($nntp, $files[$par]) : null;
            $found = $bin ? Par2::fileNames($bin) : [];
            if ($found) {
                // Echte Größe und Anzahl der Nutzdateien merken (für den Abgleich mit der PreDB)
                $data = array_filter($found, fn ($e) => !preg_match('/\.par2$/i', $e['name']));
                if ($data) {
                    $rel->real_size = array_sum(array_column($data, 'length'));
                    $rel->real_files = count($data);
                }
                $real = Par2::releaseName($found);
                if ($real) {
                    $rel->name = mb_substr($real, 0, 500);
                    $rel->obfuscated = Obfuscation::looks($real);
                }
                $names = array_merge($names, array_column($found, 'name'));
                $this->line("{$rel->id}: Name aufgelöst -> {$rel->name}");
            }
        }

        // 2) RAR-Header auf Verschlüsselung prüfen
        $rar = $this->pick($files, '/\.rar$/i', '/\.part(?!0*1\.rar)\d+\.rar$/i');
        if ($rar && $rel->status === 'ok' && !$rel->nzb_password) { // bekanntes Passwort: nichts zu beanstanden
            $bin = $this->firstSegment($nntp, $files[$rar], 512);
            if ($bin !== null && RarInspector::isEncrypted($bin) === true) {
                $rel->status = 'passworded';
                $this->line("{$rel->id}: passwortgeschützt");
            }
        }

        // 3) Mit den echten Dateinamen neu einordnen
        $rel->category_id = \App\Services\Categorizer::detect($rel->name, $names);
        if (!$rel->locked && $rel->status === 'ok') {
            $rel->status = Classifier::status($rel->name, $names, (int) $rel->size, \App\Models\Blacklist::matches($rel->poster, $rel->obfuscated ? null : $rel->name), $rel->isImported() ? 0 : Classifier::minSize((int) $rel->category_id), (array) config('indexer.spam_words'));
            if ($rel->status === 'passworded' && ($rel->nzb_password || $rel->isImported())) {
                $rel->status = 'ok';
            }
        }
    }

    /** Wählt die Datei mit passender Endung; $exclude-Treffer nur, wenn nichts anderes da ist. */
    private function pick(array $files, string $include, string $exclude): ?string
    {
        $best = null;
        foreach ($files as $name => $f) {
            if (!preg_match($include, $name) || preg_match($exclude, $name)) {
                continue;
            }
            if ($best === null || $f['total'] < $files[$best]['total']) {
                $best = $name;
            }
        }
        if ($best === null) {
            foreach ($files as $name => $f) {
                if (preg_match($include, $name)) {
                    return $name;
                }
            }
        }
        return $best;
    }

    /**
     * Sieht die Artikel-Liste nach einem Post ohne Betreff-Information aus? Dann sind die "Dateinamen"
     * die zufälligen Betreffzeilen: keine Endung, je ein Artikel.
     */
    public static function looksBlind(array $files): bool
    {
        if (count($files) < 3) {
            return false;
        }
        foreach ($files as $name => $f) {
            if (preg_match('/\.[A-Za-z0-9]{2,4}$/', (string) $name) || (int) ($f['total'] ?? 0) > 1) {
                return false;
            }
        }
        return true;
    }

    /**
     * Holt aus dem yEnc-Kopf eines Artikels den echten Dateinamen, die Teilezahl je Datei und die Dateigröße.
     * Daraus werden Größe und Dateianzahl des Releases geschätzt, damit die PreDB es benennen kann.
     */
    private function resolveBlind(Nntp $nntp, Release $rel): bool
    {
        $files = $rel->files;
        // Den Artikel mit den meisten Bytes nehmen: das ist ein RAR-Teil, nicht die nfo oder das Bild
        $best = null;
        $bestBytes = -1;
        $bytes = 0;
        foreach ($files as $name => $f) {
            foreach ((array) ($f['segs'] ?? []) as $seg) {
                $b = (int) ($seg['bytes'] ?? 0);
                $bytes += $b;
                if ($b > $bestBytes) {
                    $bestBytes = $b;
                    $best = $seg;
                }
            }
        }
        if (!$best || !isset($best['id'])) {
            return false;
        }
        $lines = $nntp->body((string) $best['id']);
        $head = trim((string) ($lines[0] ?? ''));
        if (!str_starts_with($head, '=ybegin')) {
            return false;
        }
        $teile = preg_match('/\btotal=(\d+)/', $head, $m) ? max(1, (int) $m[1]) : 1;
        $name = preg_match('/\bname=(.+)$/', $head, $m) ? trim($m[1]) : '';

        $rel->real_size = (int) round($bytes / \App\Services\Pre\PreMatcher::YENC_OVERHEAD);
        $rel->real_files = max(1, (int) round(count($files) / $teile));
        $rel->real_exact = false;   // geschätzt, nicht aus der PAR2

        $basis = (string) preg_replace('/\.(part\d+|vol\d+\+\d+)?\.?(rar|r\d{2,3}|par2|nfo|sfv|jpg|jpeg|png|txt|mkv|mp4|avi)$/i', '', $name);
        if ($basis !== '' && mb_strlen($basis) >= 8) {
            $rel->name = mb_substr($basis, 0, 500);
        }
        $this->line(sprintf('%d: Post ohne Betreff gelesen -> %s (%d Dateien geschätzt, %s)', $rel->id, $rel->name,
            $rel->real_files, \App\Support\Format::bytes((int) $rel->real_size)));
        return true;
    }

    private function firstSegment(Nntp $nntp, array $file, ?int $limit = null): ?string
    {
        $segs = $file['segs'];
        $first = $segs[min(array_keys($segs))];
        $lines = $nntp->body($first['id']);
        return $lines === null ? null : Yenc::decode($lines, $limit);
    }
}
