<?php
namespace App\Services;

/** Entscheidet ok | spam | passworded anhand von Name, Dateiliste und Größe. Reine PHP-Klasse. */
class Classifier
{
    private const EXEC = ['exe', 'scr', 'bat', 'com', 'cmd', 'vbs', 'vbe', 'js', 'jse', 'wsf', 'lnk', 'msi', 'pif', 'hta', 'jar'];
    private const SKIP = ['par2', 'nfo', 'sfv', 'nzb', 'txt', 'jpg', 'jpeg', 'png', 'url', 'srr', 'srs'];

    /**
     * Mindestgröße in Bytes für eine Kategorie. Reihenfolge: Admin-Wert der Kategorie, Admin-Wert der Hauptkategorie,
     * Standard aus der .env (min_size_mb, nur Hauptkategorien). Nie kleiner als die allgemeine Grenze (INDEXER_MIN_SIZE).
     * Admin-Wert 0 = keine eigene Grenze.
     */
    public static function minSizeFor(int $categoryId, int $global, array $byCategoryMb, array $overridesMb = []): int
    {
        $main = intdiv(max(0, $categoryId), 1000) * 1000;
        $mb = $overridesMb[$categoryId] ?? $overridesMb[$main] ?? $byCategoryMb[$main] ?? 0;
        return max($global, (int) $mb > 0 ? (int) $mb * 1048576 : 0);
    }

    /** Admin-Werte (Admin > Mindestgrößen): Kategorie => MB */
    public static function overrides(): array
    {
        $raw = json_decode((string) \App\Models\Setting::get('min_size_mb', ''), true);
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $cat => $mb) {
            if (is_numeric($cat) && is_numeric($mb) && (int) $mb >= 0) {
                $out[(int) $cat] = (int) $mb;
            }
        }
        return $out;
    }

    public static function minSize(int $categoryId): int
    {
        return self::minSizeFor($categoryId, (int) config('indexer.min_size'), (array) config('indexer.min_size_mb'), self::overrides());
    }

    public static function status(
        string $name,
        array $files,
        int $size,
        bool $blacklisted = false,
        int $minSize = 0,
        array $spamWords = []
    ): string {
        if ($blacklisted) {
            return 'spam';
        }
        foreach ($spamWords as $w) {
            if ($w !== '' && stripos($name, $w) !== false) {
                return 'spam';
            }
        }

        $payload = [];
        foreach ($files as $f) {
            $e = strtolower(pathinfo((string) $f, PATHINFO_EXTENSION));
            if (!in_array($e, self::SKIP, true)) {
                $payload[] = $e;
            }
        }
        // Nur ausführbare Dateien = Malware-Risiko
        if ($payload && !array_diff($payload, self::EXEC)) {
            return 'spam';
        }
        if ($minSize > 0 && $size < $minSize) {
            return 'spam';
        }
        if (preg_match('/pass(w(or)?d|wort)|\{\{[^}]+\}\}|[-_.]pw[-_.]/i', $name)) {
            return 'passworded';
        }
        return 'ok';
    }
}
