<?php
namespace App\Console\Commands;

use App\Models\Release;
use App\Services\ReleaseBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Ordnet Releases neu ein (Kategorie, Spam-Status, Verschleierung).
 *
 * Bei Millionen Releases dauert ein voller Durchlauf Stunden. Darum merkt sich der Befehl,
 * wie weit er gekommen ist: Wird er abgebrochen (Neustart, Update, SIGTERM), macht der
 * nächste Lauf dort weiter statt von vorne.
 */
class Recategorize extends Command
{
    protected $signature = 'indexer:recategorize
        {--if-changed : nur wenn sich Regeln oder Blacklist geändert haben (für den Zeitplan)}
        {--limit=0 : höchstens so viele Releases pro Lauf (0 = alle)}';
    protected $description = 'Ordnet alle Releases neu ein (Kategorie, Spam-Status, Verschleierung)';

    /** Pro Zeitplan-Lauf, damit ein Abbruch höchstens diesen Teil kostet. */
    private const BATCH = 200000;

    private bool $stop = false;

    public function handle(ReleaseBuilder $builder): int
    {
        $auto = (bool) $this->option('if-changed');
        $offen = (array) Cache::get('recategorize.pending', []);

        if ($auto && !$offen) {
            $offen = $this->whatChanged();
            if (!$offen) {
                return self::SUCCESS;
            }
            Cache::forever('recategorize.pending', $offen);
            Cache::forget('recategorize.cursor');
            $this->info($offen['grund']);
        }
        if (!$auto && !$offen) {
            $offen = ['scope' => 'all', 'grund' => 'Alle Releases werden neu eingeordnet.'];
            Cache::forever('recategorize.pending', $offen);
            Cache::forget('recategorize.cursor');
        }

        $limit = (int) $this->option('limit') ?: ($auto ? self::BATCH : 0);
        $cursor = (int) Cache::get('recategorize.cursor', 0);
        $this->catchStop();

        $query = Release::query()->orderBy('id');
        if (($offen['scope'] ?? 'all') !== 'all') {
            $query->where(function ($q) use ($offen) {
                foreach ((array) $offen['scope'] as $main) {
                    $q->orWhereBetween('category_id', [(int) $main, (int) $main + 999]);
                }
            });
        }

        $n = 0;
        $geaendert = 0;
        $fertig = true;

        while (true) {
            $holen = $limit > 0 ? min(100, $limit - $n) : 100;   // mit Artikel-Listen, darum kleine Blöcke
            $chunk = (clone $query)->where('id', '>', $cursor)->limit($holen)->get();
            if ($chunk->isEmpty()) {
                break;
            }
            foreach ($chunk as $rel) {
                if (!$rel->inspected) {
                    // Neu bewerten, aber "kein brauchbarer Name" (z.B. "1" aus einem verschleierten Post) bleibt verschleiert
                    $rel->obfuscated = \App\Services\Obfuscation::looks($rel->name)
                        || ($rel->obfuscated && !\App\Services\SubjectParser::meaningful($rel->name));
                }
                $vorher = $rel->category_id;
                $builder->classify($rel);
                if ($rel->category_id !== $vorher) {
                    $geaendert++;
                }
                if ($rel->status === 'spam' && !$rel->locked && !config('indexer.store_spam') && $rel->files !== []
                    && \App\Models\Blacklist::matches($rel->poster, $rel->obfuscated ? null : $rel->name)) {
                    $rel->files = []; // Spam braucht keine Artikel-Liste (INDEXER_STORE_SPAM=false)
                }
                $rel->save();
                $cursor = (int) $rel->id;
                $n++;
            }
            Cache::forever('recategorize.cursor', $cursor);   // nach jedem Block, damit ein Abbruch wenig kostet
            if ($n % 100000 === 0) {
                $this->info($this->zahl($n) . ' geprüft, ' . $this->zahl($geaendert) . ' umsortiert ...');
            }
            if ($this->stop || ($limit > 0 && $n >= $limit)) {
                $fertig = false;
                break;
            }
        }

        if ($fertig) {
            Cache::forever('categorizer.version', \App\Services\Categorizer::VERSION);
            Cache::forget('recategorize.pending');
            Cache::forget('recategorize.cursor');
            $this->info($this->zahl($n) . ' Releases geprüft, ' . $this->zahl($geaendert) . ' in eine andere Kategorie verschoben. Fertig.');
        } else {
            $this->info($this->zahl($n) . ' Releases geprüft, ' . $this->zahl($geaendert) . ' verschoben. '
                . ($this->stop ? 'Abgebrochen' : 'Pause') . ' bei Release ' . $this->zahl($cursor) . ', der nächste Lauf macht dort weiter.');
        }

        return self::SUCCESS;
    }

    /** Warum soll neu eingeordnet werden? Leeres Ergebnis = nichts zu tun. */
    private function whatChanged(): array
    {
        $rules = (int) Cache::get('categorizer.version') !== \App\Services\Categorizer::VERSION;
        $blacklist = (bool) Cache::pull('blacklist.changed');
        // Admin > Kategorien geändert: nur die betroffenen Hauptkategorien (oder alle bei neuer Hauptkategorie)
        $recheck = (array) Cache::pull('categories.recheck', []);

        if ($rules) {
            return ['scope' => 'all', 'grund' => 'Kategorie-Regeln wurden geändert (Update), ordne alle Releases neu ein.'];
        }
        if ($blacklist) {
            return ['scope' => 'all', 'grund' => 'Blacklist wurde geändert, prüfe alle Releases neu.'];
        }
        if ($recheck && in_array('all', $recheck, true)) {
            return ['scope' => 'all', 'grund' => 'Neue Hauptkategorie, ordne alle Releases neu ein.'];
        }
        if ($recheck) {
            return ['scope' => array_values($recheck), 'grund' => 'Kategorien geändert, ordne neu ein: ' . implode(', ', $recheck)];
        }
        return [];
    }

    /** Beim Beenden (Neustart, Update) sauber anhalten und den Stand behalten. */
    private function catchStop(): void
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

    private function zahl(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }
}
