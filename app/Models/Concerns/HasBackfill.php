<?php
namespace App\Models\Concerns;

use App\Support\BackfillPlan;

/**
 * Rückstand einer Newsgroup: mehrere Prozesse können gleichzeitig Stücke davon abholen.
 * Jeder Zugriff läuft über backfillStep(), das den Stand unter einer Sperre liest und schreibt.
 */
trait HasBackfill
{
    /**
     * Führt $fn unter Sperre aus. $fn bekommt (Bereiche, laufende Stücke, last_article aus der Datenbank)
     * und liefert [Ergebnis] (nichts schreiben) oder [Ergebnis, Bereiche, Stücke, weitere Spalten].
     */
    abstract protected function backfillStep(callable $fn): mixed;

    /** Neuen Rückstand merken und den Lesestand direkt dahinter setzen. */
    public function pushBackfill(int $lo, int $hi): void
    {
        $this->backfillStep(fn (array $r, array $c) => [null, BackfillPlan::add($r, $lo, $hi), $c, ['last_article' => $hi]]);
    }

    /** Alles vergessen (Gruppe wird neu eingelesen). */
    public function clearBackfill(): void
    {
        $this->backfillStep(fn () => [null, [], [], []]);
    }

    /**
     * Jüngstes Stück für diesen Prozess abholen. null = nichts mehr da oder Gruppe wurde zurückgesetzt.
     * @param callable(string): bool $alive lebt der Prozess mit dieser Nummer noch?
     * @return array{0:int,1:int}|null
     */
    public function claimBackfill(string $key, int $size, int $low, callable $alive): ?array
    {
        return $this->backfillStep(function (array $r, array $c, int $last) use ($key, $size, $low, $alive) {
            if ($last === 0) {
                return [null];
            }
            [$r, $c] = BackfillPlan::reap(BackfillPlan::clean($r, $low), $c, $alive, $key);
            [$chunk, $r, $c] = BackfillPlan::claim($r, $c, $key, $size);
            return [$chunk, $r, $c, []];
        });
    }

    /**
     * Fortschritt im eigenen Stück speichern: übrig ist noch [$lo, $hi] (leer, wenn $hi < $lo).
     * Liefert die offenen Artikel der Gruppe, oder null, wenn aufgehört werden soll (im Admin "Neu einlesen").
     */
    public function progressBackfill(string $key, int $lo, int $hi): ?int
    {
        return $this->backfillStep(function (array $r, array $c, int $last) use ($key, $lo, $hi) {
            if ($last === 0 || !isset($c[$key])) {
                return [null];
            }
            if ($hi < $lo) {
                unset($c[$key]);
            } else {
                $c[$key] = [$lo, $hi];
            }
            return [BackfillPlan::open($r, $c), $r, $c, []];
        });
    }

    /** Eigenes, nicht fertig gelesenes Stück zurücklegen. */
    public function releaseBackfill(string $key): void
    {
        $this->backfillStep(function (array $r, array $c, int $last) use ($key) {
            if ($last === 0 || !isset($c[$key])) {
                return [null];
            }
            $r = BackfillPlan::add($r, $c[$key][0], $c[$key][1], PHP_INT_MAX);
            unset($c[$key]);
            return [null, $r, $c, []];
        });
    }

    /** Artikel, die noch nachzuholen sind. */
    public function backfillOpen(): int
    {
        return BackfillPlan::open($this->backfill_ranges, $this->backfill_claims);
    }
}
