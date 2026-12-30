<?php
namespace App\Console\Commands;

use App\Models\Download;
use App\Models\Payment;
use App\Models\Release;
use Illuminate\Console\Command;

class CleanupReleases extends Command
{
    protected $signature = 'indexer:cleanup {--nur-klein : nur die kleinen verschleierten Releases wegräumen (läuft stündlich)}';
    protected $description = 'Löscht alte, unvollständige, verschleierte, passwortgeschützte und Spam-Releases sowie alte Logs';

    public function handle(): int
    {
        $min = config('indexer.min_completion');

        // Kleine verschleierte Releases: In Gruppen mit verschleierten Posts kommen davon Zehntausende pro Stunde.
        // Ein Film sind sie nie, einen Namen bekommen sie nie. Deshalb gehen sie nach Stunden weg, nicht erst nach Tagen.
        $kleinMb = (int) config('indexer.delete_obfuscated_small_mb');
        $kleinStd = max(1, (int) config('indexer.delete_obfuscated_small_hours'));
        $klein = $kleinMb > 0
            ? $this->purge(Release::where('obfuscated', true)->where('locked', false)
                ->where('size', '<', $kleinMb * 1024 * 1024)
                ->where('created_at', '<', now()->subHours($kleinStd)), 'klein und verschleiert')
            : 0;
        if ($this->option('nur-klein')) {
            $satz = "$klein kleine verschleierte Releases gelöscht.";
            $this->info($satz);
            $this->protokoll($satz);
            // Stündlich festhalten, wie viele Releases in den Index gekommen und herausgefallen sind.
            // Ohne das ist später nicht nachvollziehbar, warum der Index geschrumpft ist.
            if ($bericht = \App\Services\Search\ReleaseIndex::bewegungsberichtUndReset()) {
                $this->info($bericht);
                $this->protokoll($bericht);
            }
            return self::SUCCESS;
        }

        $old = $this->purge(Release::where('posted_at', '<', now()->subDays(config('indexer.retention_days'))), 'alt');
        $incomplete = $this->purge(Release::where('completion', '<', $min)->where('locked', false)
            ->where('updated_at', '<', now()->subDays(max(1, (int) config('indexer.delete_incomplete_days')))), 'unvollständig');
        $spam = $this->purge(Release::where('status', 'spam')->where('locked', false)
            ->where('updated_at', '<', now()->subDays(max(1, (int) config('indexer.delete_spam_days')))), 'Spam');

        // Fertige Releases unter der Mindestgröße ihrer Kategorie (Admin > Mindestgrößen), auch alte von vor der Regel.
        // Von Hand freigegebene bleiben. Ein Durchgang je Grenze, Kategorien mit gleicher Grenze zusammen.
        $small = 0;
        $global = (int) config('indexer.min_size');
        $byLimit = [];
        foreach (array_keys((array) config('indexer.categories')) as $cat) {
            $limit = \App\Services\Classifier::minSize((int) $cat);
            if ($limit > $global) {
                $byLimit[$limit][] = (int) $cat;
            }
        }
        foreach ($byLimit as $limit => $cats) {
            $small += $this->purge(Release::whereIn('category_id', $cats)
                ->where('size', '<', $limit)
                ->where('completion', '>=', $min)->where('locked', false)
                ->whereNull('nzb_date')   // eingelesene NZBs: hat jemand bewusst hochgeladen
                // Upload-Zeit (posted_at): updated_at ändern Metadaten-/PreDB-Abgleich ständig, created_at ist beim Backfill ganz frisch
                ->where('posted_at', '<', now()->subHours(max(1, (int) config('indexer.delete_small_hours')))), 'zu klein');
        }

        // Verschleierte, die auch nach X Tagen keinen echten Namen bekommen haben (0 = aus)
        $obfDays = (int) config('indexer.delete_obfuscated_days');
        $obf = $obfDays > 0
            ? $this->purge(Release::where('obfuscated', true)->where('locked', false)->where('created_at', '<', now()->subDays($obfDays)), 'verschleiert')
            : 0;

        // Passwortgeschützte nach X Tagen (0 = aus); von Hand freigegebene bleiben
        $pwDays = (int) config('indexer.delete_passworded_days');
        $pw = $pwDays > 0
            ? $this->purge(Release::where('status', 'passworded')->where('locked', false)->where('created_at', '<', now()->subDays($pwDays)), 'mit Passwort')
            : 0;
        $dl = Download::where('created_at', '<', now()->subDays(90))->delete();
        $pay = Payment::where('status', 'pending')->where('created_at', '<', now()->subDays(30))->delete();

        $satz = "Gelöscht: $old alt, $incomplete unvollständig, $spam Spam, $small zu klein, $obf verschleiert, $pw mit Passwort, $klein klein und verschleiert, $dl Download-Einträge, $pay offene Zahlungen.";
        $this->info($satz);
        $this->protokoll($satz);
        if ($bericht = \App\Services\Search\ReleaseIndex::bewegungsberichtUndReset()) {
            $this->info($bericht);
            $this->protokoll($bericht);
        }
        return self::SUCCESS;
    }

    /**
     * Schreibt die Zusammenfassung zusätzlich ins Log.
     *
     * $this->info() geht nur auf die Konsole. Im Zeitplan wird diese Ausgabe verworfen, deshalb liess
     * sich bisher nicht nachsehen, was eine Aufräumrunde weggeräumt hat ("grep Gelöscht:" fand nichts).
     */
    private function protokoll(string $satz): void
    {
        \Illuminate\Support\Facades\Log::info('Aufräumen: ' . $satz);
    }

    /**
     * Löscht in Blöcken und geht dabei einmal der ID nach durch die Tabelle (where id > letzte). Früher begann jede Runde
     * wieder vorne und las dieselben nicht passenden Zeilen immer wieder: bei Millionen Releases dauerte das Tage.
     */
    private function purge($query, string $label = ''): int
    {
        $total = 0;
        $last = 0;
        $max = (int) Release::max('id');
        while ($last < $max) {
            $ids = (clone $query)->where('id', '>', $last)->where('id', '<=', $last + self::WINDOW)->pluck('id');
            if ($ids->isNotEmpty()) {
                foreach ($ids->chunk(1000) as $chunk) {
                    $total += Release::whereIn('id', $chunk)->delete();
                    \App\Services\Search\ReleaseIndex::remove($chunk->values()->all());
                }
            }
            $last += self::WINDOW;
            if ($label !== '' && $this->output->isDecorated()) {
                $this->output->write(sprintf("\r%s: %s gelöscht (%d %%)", $label, number_format($total, 0, ',', '.'), min(100, (int) ($last / max(1, $max) * 100))));
            }
        }
        if ($label !== '' && $this->output->isDecorated()) {
            $this->output->write("\r" . str_repeat(' ', 60) . "\r");
        }
        return $total;
    }

    /** IDs pro Durchgang: der Primärschlüssel begrenzt die Suche, jede Zeile wird nur einmal gelesen */
    private const WINDOW = 20000;
}
