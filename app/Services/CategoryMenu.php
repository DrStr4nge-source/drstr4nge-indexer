<?php
namespace App\Services;

/**
 * Deutsche Namen und Baum der Kategorien für Menü und Seiten.
 * Eigene Kategorien aus dem Admin sind dabei, weil sie in config('indexer.categories') stehen.
 */
class CategoryMenu
{
    /** Hauptkategorien auf Deutsch (alles andere behält seinen Namen). */
    public const MAIN = [
        'Movies' => 'Filme', 'TV' => 'Serien', 'Audio' => 'Audio', 'PC' => 'PC',
        'Console' => 'Konsolen', 'XXX' => 'XXX', 'Other' => 'Sonstiges',
    ];

    /** Unterkategorien auf Deutsch (nur wo der englische Name unklar ist). */
    public const SUB = [
        'Games' => 'Spiele', 'Ebook' => 'Bücher', 'Audiobook' => 'Hörbücher',
        'Doku' => 'Doku', 'Sport' => 'Sport', 'Anime' => 'Anime',
    ];

    /** Kurzer Name einer Unterkategorie: aus "Movies/HD" wird "HD". */
    public static function short(string $name): string
    {
        $part = str_contains($name, '/') ? substr($name, strrpos($name, '/') + 1) : $name;
        return self::SUB[$part] ?? $part;
    }

    public static function mainName(string $name): string
    {
        return self::MAIN[$name] ?? $name;
    }

    /**
     * Baum: Hauptkategorie-ID => ['name' => 'Filme', 'raw' => 'Movies', 'subs' => [ID => 'HD', ...]]
     * @return array<int, array{name:string, raw:string, subs:array<int,string>}>
     */
    public static function tree(): array
    {
        $cats = (array) config('indexer.categories', []);
        $out = [];
        foreach ($cats as $id => [$name, $parent]) {
            if ($parent === null) {
                $out[(int) $id] = ['name' => self::mainName($name), 'raw' => $name, 'subs' => []];
            }
        }
        foreach ($cats as $id => [$name, $parent]) {
            if ($parent !== null && isset($out[(int) $parent])) {
                $out[(int) $parent]['subs'][(int) $id] = self::short($name);
            }
        }
        return $out;
    }

    /** Hauptkategorie-ID zu einer beliebigen Kategorie-ID (oder 0). */
    public static function mainOf(?int $id): int
    {
        if (!$id) {
            return 0;
        }
        $c = config("indexer.categories.$id");
        return $c ? (int) ($c[1] ?? $id) : 0;
    }
}
