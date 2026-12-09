<?php
namespace App\Console\Commands;

use App\Models\Predb;
use App\Models\Release;
use App\Services\ReleaseBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Repariert Release-Namen, die vor 1.36.0 am Bindestrich zerlegt wurden.
 *
 * SubjectParser::cleanPrefix() hat bis 1.35.2 an jedem Bindestrich geteilt und mit " - " wieder
 * zusammengesetzt: aus "Show.S01E01.720p.WEB-DL.x264-TEAM" wurde "Show.S01E01.720p.WEB - DL.x264 - TEAM".
 * Die Betreffzeile wird nicht gespeichert, der Schaden ist aber umkehrbar: " - " wird wieder "-".
 *
 * Angefasst wird nur, was danach wie ein Szenename aussieht (keine Leerzeichen mehr, Punkte drin).
 * Ein Name wie "Artist - Album" bleibt also unberührt. Mit --nur-mit-pre wird zusätzlich verlangt,
 * dass der reparierte Name wirklich in der PreDB steht - das ist der sicherste Weg.
 *
 * Der Schlüssel (guid) wird mitgezogen, wo er sich aus dem Namen ergibt. Ohne das würde der Crawler
 * beim nächsten Teil desselben Releases ein zweites Release anlegen.
 */
class RepairNames extends Command
{
    protected $signature = 'indexer:repair-names
        {--dry-run : nichts ändern, nur zählen und Beispiele zeigen}
        {--nur-mit-pre : nur umbenennen, wenn der reparierte Name in der PreDB steht}
        {--limit=0 : höchstens so viele Releases pro Lauf (0 = alle)}
        {--beispiele=15 : so viele Beispiele ausgeben}
        {--von-vorne : beim ersten Release anfangen statt beim letzten Stand}';
    protected $description = 'Am Bindestrich zerlegte Release-Namen reparieren (Schaden bis 1.35.2)';

    private bool $stop = false;

    /**
     * Der reparierte Name, oder null wenn dieser Name nicht angefasst werden darf.
     * Bewusst streng: lieber einen kaputten Namen stehen lassen als einen guten zerstören.
     */
    public static function repariert(string $name): ?string
    {
        if (!str_contains($name, ' - ')) {
            return null;
        }
        $neu = str_replace(' - ', '-', $name);
        if ($neu === $name || preg_match('/\s/', $neu)) {
            return null;                        // noch Leerzeichen übrig: kein Szenename
        }
        if (!str_contains($neu, '.') || mb_strlen($neu) < 10 || mb_strlen($neu) > 500) {
            return null;                        // Szenenamen sind punktgetrennt
        }
        return $neu;
    }

    public function handle(ReleaseBuilder $builder): int
    {
        $trocken = (bool) $this->option('dry-run');
        $nurPre = (bool) $this->option('nur-mit-pre');
        $limit = max(0, (int) $this->option('limit'));
        $zeigen = max(0, (int) $this->option('beispiele'));
        if ($this->option('von-vorne')) {
            Cache::forget('repair-names.cursor');
        }
        $cursor = $trocken ? 0 : (int) Cache::get('repair-names.cursor', 0);
        $this->catchStop();

        // locked = vom Admin festgehalten, das bleibt unangetastet
        $query = Release::query()->where('locked', false)->where('name', 'like', '% - %')->orderBy('id');

        $geprueft = 0;
        $geaendert = 0;
        $ohnePre = 0;
        $doppelt = 0;
        $uebersprungen = 0;
        $fertig = true;

        while (true) {
            $holen = $limit > 0 ? min(500, $limit - $geprueft) : 500;
            if ($holen <= 0) {
                break;
            }
            $chunk = (clone $query)->where('id', '>', $cursor)->limit($holen)->get();
            if ($chunk->isEmpty()) {
                break;
            }
            foreach ($chunk as $rel) {
                $cursor = (int) $rel->id;
                $geprueft++;
                $neu = self::repariert((string) $rel->name);
                if ($neu === null) {
                    $uebersprungen++;
                    continue;
                }
                if ($nurPre && !Predb::where('title', $neu)->exists()) {
                    $ohnePre++;
                    continue;
                }
                $neuerGuid = $this->guidFuer($rel, $neu);
                if ($neuerGuid !== null && Release::where('guid', $neuerGuid)->where('id', '!=', $rel->id)->exists()) {
                    $doppelt++;                 // richtig benanntes Release gibt es schon (nach dem Update angelegt)
                    continue;
                }
                if ($zeigen > 0) {
                    $this->line("  $rel->name\n  -> $neu");
                    $zeigen--;
                }
                $geaendert++;
                if ($trocken) {
                    continue;
                }
                $rel->name = $neu;
                if ($neuerGuid !== null) {
                    $rel->guid = $neuerGuid;
                }
                $rel->meta_checked = false;     // Cover und Filminfos neu holen, der Titel war ja falsch
                $rel->pre_checked_at = null;    // und den Pre-Abgleich noch einmal versuchen
                $builder->classify($rel);       // Kategorie hängt am Namen
                $rel->save();                   // setzt pre_id (Model) und schreibt Manticore fort
            }
            if (!$trocken) {
                Cache::forever('repair-names.cursor', $cursor);
            }
            if ($geprueft % 20000 === 0) {
                $this->info($this->zahl($geprueft) . ' geprüft, ' . $this->zahl($geaendert) . ' repariert ...');
            }
            if ($this->stop || ($limit > 0 && $geprueft >= $limit)) {
                $fertig = false;
                break;
            }
        }

        $this->newLine();
        $this->info($this->zahl($geprueft) . ' Releases mit " - " im Namen geprüft.');
        $this->info($this->zahl($geaendert) . ($trocken ? ' wären reparierbar.' : ' repariert.'));
        if ($uebersprungen) {
            $this->line($this->zahl($uebersprungen) . ' übersprungen (sieht nicht wie ein Szenename aus).');
        }
        if ($ohnePre) {
            $this->line($this->zahl($ohnePre) . ' übersprungen (kein Pre mit diesem Namen).');
        }
        if ($doppelt) {
            $this->line($this->zahl($doppelt) . ' übersprungen (richtig benanntes Release gibt es schon).');
        }
        if (!$fertig) {
            $this->info(($this->stop ? 'Abgebrochen' : 'Pause') . ' bei Release ' . $this->zahl($cursor)
                . ', der nächste Lauf macht dort weiter (--von-vorne setzt zurück).');
        } else {
            Cache::forget('repair-names.cursor');
            if (!$trocken) {
                $this->info('Fertig. Cover, Filminfos und Pre-Zuordnung holt der Zeitplan nach.');
            }
        }

        return self::SUCCESS;
    }

    /**
     * Neuer Schlüssel für den reparierten Namen, oder null wenn der Schlüssel nicht aus dem Namen kommt
     * (verschleierte Posts, Blind-Posts, pro Datei gebildete Schlüssel). Erkannt wird das daran, dass
     * sich der gespeicherte Schlüssel aus dem alten Namen nachrechnen lässt - genau so bildet ihn
     * ReleaseBuilder::ingest().
     */
    private function guidFuer(Release $rel, string $neu): ?string
    {
        foreach (['', 'f|'] as $art) {
            $vorsatz = $rel->newsgroup_id . '|' . $rel->poster . '|' . $art;
            if (sha1($vorsatz . mb_strtolower((string) $rel->name)) === $rel->guid) {
                return sha1($vorsatz . mb_strtolower($neu));
            }
        }
        return null;
    }

    /** Beim Beenden (Neustart, Update) sauber anhalten und den Stand behalten. */
    private function catchStop(): void
    {
        if (!function_exists('pcntl_async_signals')) {
            return;
        }
        pcntl_async_signals(true);
        foreach ([SIGTERM, SIGINT, SIGHUP] as $sig) {
            pcntl_signal($sig, fn () => $this->stop = true);
        }
    }

    private function zahl(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }
}
