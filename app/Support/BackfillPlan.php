<?php
namespace App\Support;

/**
 * Buchführung über den Rückstand einer Newsgroup. Reine Rechenlogik, ohne Datenbank.
 *
 * ranges: Bereiche [von, bis], die noch niemand liest (aufsteigend sortiert).
 * claims: Stücke, die gerade ein Prozess liest: Prozessnummer => [von, bis].
 * Stirbt ein Prozess, wandert sein Stück beim nächsten Zugriff zurück in die Bereiche.
 */
final class BackfillPlan
{
    /** Nur gültige Paare, sortiert, Berührendes verbunden. Auf dem Server schon gelöschte Artikel fallen weg. */
    public static function clean(mixed $ranges, int $low = 0): array
    {
        $in = [];
        foreach (is_array($ranges) ? $ranges : [] as $r) {
            if (!is_array($r) || count($r) !== 2) {
                continue;
            }
            $lo = max((int) array_values($r)[0], $low);
            $hi = (int) array_values($r)[1];
            if ($hi >= $lo && $hi > 0) {
                $in[] = [$lo, $hi];
            }
        }
        usort($in, fn ($a, $b) => $a[0] <=> $b[0]);
        $out = [];
        foreach ($in as $r) {
            $n = count($out);
            if ($n && $r[0] <= $out[$n - 1][1] + 1) {
                $out[$n - 1][1] = max($out[$n - 1][1], $r[1]);
            } else {
                $out[] = $r;
            }
        }
        return $out;
    }

    /** Laufende Stücke prüfen: Schlüssel => [von, bis]. */
    public static function claims(mixed $claims): array
    {
        $out = [];
        foreach (is_array($claims) ? $claims : [] as $key => $r) {
            if (is_array($r) && count($r) === 2 && (int) array_values($r)[1] >= (int) array_values($r)[0]) {
                $out[(string) $key] = [(int) array_values($r)[0], (int) array_values($r)[1]];
            }
        }
        return $out;
    }

    /** Bereich aufnehmen. Wird die Liste zu lang, werden die beiden ältesten verbunden (die Lücke dazwischen wird dann noch einmal gelesen). */
    public static function add(array $ranges, int $lo, int $hi, int $max = 50): array
    {
        $ranges[] = [$lo, $hi];
        $ranges = self::clean($ranges);
        while (count($ranges) > max(1, $max)) {
            $ranges[1] = [$ranges[0][0], $ranges[1][1]];
            array_shift($ranges);
        }
        return $ranges;
    }

    /** Wie viele Artikel sind noch nachzuholen (wartend und gerade in Arbeit)? */
    public static function open(mixed $ranges, mixed $claims = null): int
    {
        $sum = 0;
        foreach ([...self::clean($ranges), ...array_values(self::claims($claims))] as [$lo, $hi]) {
            $sum += $hi - $lo + 1;
        }
        return $sum;
    }

    /**
     * Nimmt das jüngste Stück (höchstens $size Artikel) für einen Prozess.
     * @return array{0: ?array{0:int,1:int}, 1: array, 2: array} Stück (oder null), Bereiche, laufende Stücke
     */
    public static function claim(array $ranges, array $claims, string $key, int $size): array
    {
        if (isset($claims[$key])) {            // eigenes altes Stück zuerst zurücklegen
            $ranges = self::add($ranges, $claims[$key][0], $claims[$key][1], PHP_INT_MAX);
            unset($claims[$key]);
        }
        if (!$ranges) {
            return [null, $ranges, $claims];
        }
        $n = count($ranges) - 1;
        [$lo, $hi] = $ranges[$n];
        $from = max($lo, $hi - max(1, $size) + 1);
        if ($from <= $lo) {
            array_pop($ranges);
        } else {
            $ranges[$n] = [$lo, $from - 1];
        }
        $claims[$key] = [$from, $hi];
        return [[$from, $hi], $ranges, $claims];
    }

    /**
     * Stücke toter Prozesse zurück in die Bereiche legen.
     * @param callable(string): bool $alive
     * @return array{0: array, 1: array}
     */
    public static function reap(array $ranges, array $claims, callable $alive, ?string $except = null): array
    {
        foreach ($claims as $key => [$lo, $hi]) {
            if ((string) $key !== $except && !$alive((string) $key)) {
                $ranges = self::add($ranges, $lo, $hi, PHP_INT_MAX);
                unset($claims[$key]);
            }
        }
        return [$ranges, $claims];
    }

    /**
     * Verteilt Helfer-Prozesse auf die Gruppen mit dem größten Rückstand.
     * @param array<int|string,int> $open Gruppe => offene Artikel
     * @return array<int|string,int> Gruppe => Anzahl Helfer
     */
    public static function helpers(array $open, int $total, int $perGroup): array
    {
        $plan = [];
        $open = array_filter($open, fn ($n) => $n > 0);
        for ($i = 0; $i < $total && $open; $i++) {
            $best = null;
            $score = 0;
            foreach ($open as $id => $n) {
                $have = $plan[$id] ?? 0;
                if ($have < $perGroup && $n / ($have + 1) > $score) {   // +1: der Hauptprozess der Gruppe liest auch mit
                    $score = $n / ($have + 1);
                    $best = $id;
                }
            }
            if ($best === null) {
                break;
            }
            $plan[$best] = ($plan[$best] ?? 0) + 1;
        }
        return $plan;
    }
}
