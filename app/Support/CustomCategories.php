<?php
namespace App\Support;

use App\Models\Setting;
use App\Services\Categorizer;
use Illuminate\Support\Facades\Cache;

/**
 * Kategorien aus dem Admin (Admin > Kategorien). Gespeichert als JSON in settings.custom_categories:
 *   id => ['name' => 'Movies/3D', 'parent' => 2000|null, 'words' => ['3d', 'sbs'], 'not' => ['ps3'], 'only' => 2040|null]
 * 'only' ("Nur aus"): Regel greift nur, wenn das Release nach den Standard-Regeln in diese Kategorie käme.
 * Ein Eintrag mit der Nummer einer Standard-Kategorie ändert nur deren Namen und ergänzt Suchwörter.
 * Wird bei jedem Aufruf in config('indexer.categories') eingemischt (IndexerServiceProvider), dadurch kennen
 * Suche, Newznab-API (t=caps), Mindestgrößen und Aufräumen die neuen Kategorien ohne weitere Änderung.
 */
class CustomCategories
{
    public const KEY = 'custom_categories';
    public const MIN_ID = 1000;
    public const MAX_ID = 65000;   // Spalte category_id: smallint unsigned
    public const MAX_WORDS = 30;

    /** Standard-Kategorien aus config/indexer.php (vor dem Einmischen gemerkt) */
    private static ?array $builtin = null;

    public static function builtin(): array
    {
        return self::$builtin ?? (array) config('indexer.categories');
    }

    /** @return array<int, array{name:string, parent:?int, words:array, not:array}> */
    public static function all(): array
    {
        $raw = json_decode((string) Setting::get(self::KEY, ''), true);
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $id => $c) {
            if (!is_numeric($id) || !is_array($c) || trim((string) ($c['name'] ?? '')) === '') {
                continue;
            }
            $out[(int) $id] = [
                'name' => (string) $c['name'],
                'parent' => isset($c['parent']) && $c['parent'] !== null ? (int) $c['parent'] : null,
                'words' => array_values(array_filter(array_map('strval', (array) ($c['words'] ?? [])))),
                'not' => array_values(array_filter(array_map('strval', (array) ($c['not'] ?? [])))),
                'only' => isset($c['only']) && $c['only'] !== null ? (int) $c['only'] : null,
            ];
        }
        ksort($out);
        return $out;
    }

    public static function save(array $all): void
    {
        ksort($all);
        Setting::put(self::KEY, $all ? json_encode($all, JSON_UNESCAPED_UNICODE) : null);
    }

    /** In die Konfiguration einmischen und die Regeln an den Categorizer geben. Mehrfach aufrufbar. */
    public static function apply(): void
    {
        self::$builtin ??= (array) config('indexer.categories');
        $cats = self::$builtin;
        $rules = [];
        foreach (self::all() as $id => $c) {
            $isBuiltin = isset(self::$builtin[$id]);
            $parent = $isBuiltin ? self::$builtin[$id][1] : $c['parent'];
            if (!$isBuiltin && $parent !== null && !isset($cats[$parent]) && !isset(self::all()[$parent])) {
                continue; // Hauptkategorie gibt es nicht (mehr)
            }
            $cats[$id] = [$c['name'], $parent];
            if ($c['words']) {
                $rules[$id] = ['parent' => $parent, 'words' => $c['words'], 'not' => $c['not'], 'only' => $c['only']];
            }
        }
        ksort($cats);
        config(['indexer.categories' => $cats]);
        Categorizer::setCustomRules($rules);
    }

    /** Nächste freie Nummer: Unterkategorie in 10er-Schritten nach der Hauptkategorie, Hauptkategorie in 1000er-Schritten */
    public static function nextId(?int $parent): ?int
    {
        $used = (array) config('indexer.categories');
        if ($parent === null) {
            for ($id = 8000; $id <= self::MAX_ID; $id += 1000) {
                if (!isset($used[$id])) {
                    return $id;
                }
            }
            return null;
        }
        foreach ([10, 1] as $step) {   // erst runde Nummern (2060, 2070 ...), dann jede freie
            for ($id = $parent + $step; $id < $parent + 1000; $id += $step) {
                if (!isset($used[$id])) {
                    return $id;
                }
            }
        }
        return null;
    }

    /**
     * Welche Releases nach einer Änderung neu eingeordnet werden müssen: Bereich der Hauptkategorie (z.B. [2000, 2999])
     * oder alle (neue Hauptkategorie mit Suchwörtern). indexer:recategorize --if-changed arbeitet das ab.
     */
    public static function queueRecheck(?int $main): void
    {
        $q = (array) Cache::get('categories.recheck', []);
        if ($main === null) {
            $q = ['all'];
        } elseif (!in_array('all', $q, true)) {
            $q[] = $main;
            $q = array_values(array_unique($q));
        }
        Cache::forever('categories.recheck', $q);
    }
}
