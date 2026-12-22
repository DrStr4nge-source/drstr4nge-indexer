<?php
namespace App\Services\Search;

use App\Models\Release;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Hält den Manticore-Index synchron mit der Release-Tabelle. Fehler stoppen nie den Crawler. */
class ReleaseIndex
{
    /** Namensvorsatz der Cache-Zähler für die Index-Bewegung. */
    private const ZAEHLER = 'index.bewegung.';

    private static ?Manticore $client = null;

    /** Gesammelte Zähler dieses Prozesses, Schlüssel => Anzahl. */
    private static array $puffer = [];

    public static function enabled(): bool
    {
        return (bool) config('indexer.manticore.enabled');
    }

    public static function client(): Manticore
    {
        return self::$client ??= Manticore::fromConfig();
    }

    /** Für Tests: eigenen Client setzen (oder null zum Zurücksetzen). */
    public static function useClient(?Manticore $client): void
    {
        self::$client = $client;
    }

    /** Darf ein Release mit diesen Werten in der Suche erscheinen? (gleiche Regeln wie Release::visible) */
    public static function indexable(array $a): bool
    {
        return (int) ($a['completion'] ?? 0) >= (int) config('indexer.min_completion')
            && ($a['status'] ?? 'ok') === 'ok'
            && !($a['obfuscated'] ?? false);
    }

    public static function row(Release $r): array
    {
        return [
            'id' => (int) $r->id,
            'name' => (string) $r->name,
            'category_id' => (int) $r->category_id,
            'posted_at' => (int) ($r->posted_at?->getTimestamp() ?? 0),
            'size' => (int) $r->size,
        ];
    }

    /**
     * Wird nach jedem Speichern eines Releases aufgerufen.
     *
     * Die Entscheidung (eintragen, löschen oder nichts) wird SOFORT aus den Modellwerten berechnet,
     * der Netzwerkaufruf an Manticore aber erst nach dem COMMIT ausgeführt. Grund: ReleaseBuilder::store()
     * speichert unter DB::transaction() mit lockForUpdate(). Lief der Manticore-Aufruf darin, blieb die
     * Zeilensperre für die Dauer des Netzwerkaufrufs gehalten - bei hängendem Manticore bis zum Timeout
     * von 3 Sekunden. Läuft kein Transaktionsblock, führt afterCommit() den Aufruf direkt aus.
     */
    public static function sync(Release $r): void
    {
        if (!self::enabled()) {
            return;
        }
        $now = self::indexable($r->getAttributes());
        // Beim Anlegen ist getOriginal() leer. Nicht wasRecentlyCreated fragen: das bleibt für dieselbe
        // Instanz bis zum Prozessende wahr. Jedes weitere Speichern galt damit wieder als "neu" - der
        // Crawler schickte bei jedem Nachtrag einen Upsert, und ein Release, das in derselben Runde
        // Spam wurde, blieb als Geistertreffer im Suchindex stehen.
        $before = $r->getOriginal() !== [] && self::indexable($r->getOriginal());

        self::zaehleBewegung($r, $before, $now);

        if ($now && (!$before || $r->wasChanged(['name', 'category_id', 'posted_at', 'size']))) {
            $row = self::row($r);                       // Werte jetzt festhalten, nicht später lesen
            self::nachCommit(fn () => self::client()->upsert([$row]));
        } elseif ($before && !$now) {
            $id = (int) $r->id;
            self::nachCommit(fn () => self::client()->delete([$id]));
        }
    }

    /**
     * Zählt mit, wie viele Releases in den Index kommen und wieder herausfallen - und warum.
     *
     * Hintergrund: Ein Release verschwindet aus dem Index meist nicht durch Löschen, sondern durch
     * Umklassifizieren. Findet die Prüfung ein Passwort im Archiv, wird status='passworded' gesetzt,
     * und das Release ist weg - ohne Spur im Log. Am 19.11.2026 waren das 2255 Releases, die sich nur
     * noch über updated_at rekonstruieren liessen. Die Zähler hier stehen im Cache; die stündliche
     * Aufräumrunde schreibt sie ins Log und setzt sie zurück.
     */
    private static function zaehleBewegung(Release $r, bool $before, bool $now): void
    {
        if ($before === $now) {
            return;
        }
        try {
            if ($before) {
                self::zaehle(self::ZAEHLER.'raus');
                self::zaehle(self::ZAEHLER.'grund.'.self::grund($r));
            } else {
                self::zaehle(self::ZAEHLER.'rein');
            }
        } catch (\Throwable) {
            // Mitzählen darf den Crawler nie aufhalten
        }
    }

    /**
     * Zählt einen Schlüssel um eins hoch und legt ihn an, falls es ihn noch nicht gibt.
     *
     * Nötig, weil increment() je nach Zwischenspeicher verschieden arbeitet: Im Arbeitsspeicher und
     * in Dateien wird ein fehlender Schlüssel angelegt, in der Datenbank (unsere Vorgabe) nicht -
     * dort kommt nur false zurück und es passiert nichts. Genau daran sind die Zähler bisher
     * gescheitert: drei Wochen lang stand keine einzige "Index-Bewegung" im Log.
     *
     * Gezählt wird nur im Arbeitsspeicher, geschrieben erst beim Prozessende. Sonst stünde bei über
     * einer Million Bewegungen am Tag jeder Crawler-Prozess für jedes Release auf derselben Zeile
     * der cache-Tabelle an - und das mitten in der Speicher-Transaktion von ReleaseBuilder::store(),
     * also unter Zeilensperre. Ein Zähler darf den Crawler nicht ausbremsen.
     */
    private static function zaehle(string $key): void
    {
        if (self::$puffer === []) {
            register_shutdown_function([self::class, 'zaehlerSchreiben']);
        }
        self::$puffer[$key] = (self::$puffer[$key] ?? 0) + 1;
    }

    /**
     * Schreibt die gesammelten Zähler in den Zwischenspeicher. Läuft beim Prozessende von selbst.
     *
     * Erst increment, dann bei Bedarf anlegen: increment() arbeitet je nach Zwischenspeicher
     * verschieden - im Arbeitsspeicher und in Dateien wird ein fehlender Schlüssel angelegt,
     * in der Datenbank (unsere Vorgabe) nicht, dort kommt nur false zurück und es passiert nichts.
     * Genau daran sind die Zähler bisher gescheitert: drei Wochen lang stand keine einzige
     * "Index-Bewegung" im Log.
     */
    public static function zaehlerSchreiben(): void
    {
        $puffer = self::$puffer;
        self::$puffer = [];
        foreach ($puffer as $key => $n) {
            try {
                if (Cache::increment($key, $n) === false) {
                    Cache::add($key, 0);
                    Cache::increment($key, $n);
                }
            } catch (\Throwable) {
                // Mitzählen darf den Crawler nie aufhalten
            }
        }
    }

    /** Warum ist dieses Release nicht mehr im Index? */
    private static function grund(Release $r): string
    {
        $a = $r->getAttributes();
        if (($a['status'] ?? 'ok') !== 'ok') {
            return (string) $a['status'];                       // passworded, spam, ...
        }
        if (!empty($a['obfuscated'])) {
            return 'verschleiert';
        }
        if ((int) ($a['completion'] ?? 0) < (int) config('indexer.min_completion')) {
            return 'unvollstaendig';
        }
        return 'unbekannt';
    }

    /**
     * Gibt die gesammelten Zähler als Satz zurück und setzt sie zurück.
     * Wird von indexer:cleanup aufgerufen. Gibt null zurück, wenn sich nichts bewegt hat.
     */
    public static function bewegungsberichtUndReset(): ?string
    {
        self::zaehlerSchreiben();                               // offene Zähler dieses Prozesses zuerst
        try {
            $raus = (int) (Cache::get(self::ZAEHLER.'raus') ?: 0);
            $rein = (int) (Cache::get(self::ZAEHLER.'rein') ?: 0);
            if ($raus === 0 && $rein === 0) {
                return null;
            }
            $teile = [];
            foreach (['passworded' => 'Passwort', 'spam' => 'Spam', 'verschleiert' => 'verschleiert',
                      'unvollstaendig' => 'unvollständig', 'unbekannt' => 'unbekannt'] as $key => $wort) {
                $n = (int) (Cache::get(self::ZAEHLER.'grund.'.$key) ?: 0);
                if ($n > 0) {
                    $teile[] = "$n $wort";
                    Cache::forget(self::ZAEHLER.'grund.'.$key);
                }
            }
            Cache::forget(self::ZAEHLER.'raus');
            Cache::forget(self::ZAEHLER.'rein');

            return "Index-Bewegung: $raus raus"
                .($teile ? ' ('.implode(', ', $teile).')' : '')
                .", $rein rein.";
        } catch (\Throwable) {
            return null;
        }
    }

    /** Führt $fn nach dem COMMIT aus (oder sofort, wenn keine Transaktion läuft). Fehler stoppen nie den Crawler. */
    private static function nachCommit(callable $fn): void
    {
        \Illuminate\Support\Facades\DB::afterCommit(function () use ($fn): void {
            try {
                $fn();
            } catch (\Throwable $e) {
                Log::warning('Manticore-Sync fehlgeschlagen (später indexer:search-index ausführen): ' . $e->getMessage());
            }
        });
    }

    /** @param int[] $ids */
    public static function remove(array $ids): void
    {
        if (!self::enabled() || !$ids) {
            return;
        }
        try {
            self::client()->delete($ids);
        } catch (\Throwable $e) {
            Log::warning('Manticore-Löschen fehlgeschlagen: ' . $e->getMessage());
        }
    }
}
