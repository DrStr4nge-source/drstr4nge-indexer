<?php
namespace App\Services;

/** Holt Titel, Jahr, Staffel und Folge aus einem Release-Namen. Reine PHP-Klasse. */
class TitleParser
{
    /** Bei Verbesserungen hochzählen: dann werden nicht gefundene Releases einmal erneut geprüft. */
    public const VERSION = 2;

    private const NOISE = ['german', 'english', 'french', 'multi', 'dl', 'dual', 'dubbed', 'ld', 'md', 'ac3', 'proper', 'repack',
        'internal', 'extended', 'uncut', 'unrated', 'remastered', 'dc', 'complete', 'limited', 'hdr', 'hdr10', 'truefrench', 'subbed'];
    private const QUALITY = '/(?<![a-z0-9])(480p|576p|720p|1080p|1080i|2160p|4k|uhd|bluray|blu-ray|bdrip|brrip|web-?dl|webrip|web|dvdrip|dvdscr|hdrip|hdtv|x264|x265|h\.?26[45]|hevc|xvid|remux)(?![a-z0-9])/i';

    /** @return array{type:string,title:string,year:?int,season:?int,episode:?int}|null */
    public static function parse(string $name): ?array
    {
        $roh = trim($name);
        $name = self::cutTail($roh);

        // Anime: "[Gruppe] Titel - 05 (1080p)"
        if (preg_match('/^\[[^\]]+\]\s*(.+?)\s-\s(\d{1,3})(?:v\d)?\s*(?:[\(\[]|$)/', $name, $m)) {
            $title = self::clean($m[1]);
            return $title === '' ? null : ['type' => 'tv', 'title' => $title, 'year' => null, 'season' => null, 'episode' => (int) $m[2]];
        }

        // Fansub-Datei: "[Gruppe]_Titel_12_DVD_[CRC]" oder "[Gruppe] Titel EP2 720p"
        if (($fansub = self::fansub($name, $roh)) !== null) {
            return $fansub;
        }

        $s = preg_replace('/^\[[^\]]*\]\s*/', '', $name);
        $s = str_replace(['.', '_'], ' ', $s);

        // Serie: S01E02, 1x02, S01 oder "Staffel 1" (Staffelpaket) oder Datum
        $tv = '/(?<![a-z0-9])(?:s(\d{1,2})[ -]?e(\d{1,3})|(\d{1,2})x(\d{2,3})|s(\d{1,2})|(?:season|staffel) ?(\d{1,2})|(?:19|20)\d{2}[ -]\d{2}[ -]\d{2}|(?<!-)e(\d{2,4}))(?![a-z0-9])/i';   // Datum auch mit Bindestrich; e1100 = laufende Folge (Anime)
        if (preg_match($tv, $s, $m, PREG_OFFSET_CAPTURE)) {
            $title = substr($s, 0, $m[0][1]);
            $year = null;
            if (preg_match('/^(.*?)\s*(?<![a-z0-9])((?:19|20)\d{2})\s*$/', $title, $y) && trim($y[1]) !== '') {
                $title = $y[1];
                $year = (int) $y[2];
            }
            $title = self::clean($title);
            if ($title === '') {
                return null;
            }
            $season = null;
            foreach ([1, 3, 5, 6] as $g) {   // S01E02 | 1x02 | S01 | "Staffel 1"/"Season 1"
                if (isset($m[$g]) && $m[$g][1] >= 0) {
                    $season = (int) $m[$g][0];
                    break;
                }
            }
            $episode = null;
            foreach ([2, 4, 7] as $g) {      // S01E02 | 1x02 | "E1100" (laufende Nummer ohne Staffel)
                if (isset($m[$g]) && $m[$g][1] >= 0) {
                    $episode = (int) $m[$g][0];
                    break;
                }
            }
            return ['type' => 'tv', 'title' => $title, 'year' => $year, 'season' => $season, 'episode' => $episode];
        }

        // Film: letztes Jahr vor dem ersten Qualitäts-Token
        $limit = preg_match(self::QUALITY, $s, $q, PREG_OFFSET_CAPTURE) ? $q[0][1] : strlen($s);
        if (!preg_match_all('/(?<![a-z0-9])((?:19|20)\d{2})(?![a-z0-9])/', $s, $ys, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $pick = null;
        foreach ($ys[1] as [$y, $pos]) {
            if ($pos < $limit && $pos > 0) {
                $pick = [(int) $y, $pos];
            }
        }
        if (!$pick) {
            return null;
        }
        $title = self::clean(substr($s, 0, $pick[1]));
        return $title === '' ? null : ['type' => 'movie', 'title' => $title, 'year' => $pick[0], 'season' => null, 'episode' => null];
    }

    /**
     * Schneidet den Beschreibungstext hinter dem Dateinamen ab.
     * Aus "...Himitsu_12_DVD_[F15A1FA5].mkv Nogizaka Haruka S1 Ep.01 - 12 - MKV - Anime German sub by yoda85"
     * wird "...Himitsu_12_DVD_[F15A1FA5]".
     */
    private static function cutTail(string $name): string
    {
        $kurz = (string) preg_replace('/\.(mkv|mp4|avi|m4v|mov|ts|wmv|ogm)(?![a-z0-9]).*$/i', '', $name);
        if (trim($kurz) !== '') {
            $name = $kurz;
        }
        // "- Anime German sub by jemand", "- MKV - ..." am Ende
        $name = (string) preg_replace('/\s-\s(?:anime\s)?(?:german|deutsch|english)\s(?:sub|dub)[^-]*$/i', '', $name);

        return trim($name);
    }

    /**
     * Fansub-Namen: Gruppe in eckigen Klammern, Titel, Folgennummer, dann Technisches.
     * @return array{type:string,title:string,year:?int,season:?int,episode:?int}|null
     */
    private static function fansub(string $name, string $roh = ''): ?array
    {
        if (!preg_match('/^\[[^\]]+\][ _.-]*(.+)$/', $name, $m)) {
            return null;
        }
        $rest = str_replace('_', ' ', $m[1]);
        $rest = (string) preg_replace('/\[[0-9a-f]{8}\]/i', ' ', $rest);      // Prüfsumme
        $rest = trim((string) preg_replace('/\s+/', ' ', $rest));

        // Folge: "EP2", "Ep.02", " 12 " oder " - 12"
        if (!preg_match('/^(.+?)[ .-]+(?:ep\.?[ ]?)?(\d{1,3})(?:v\d)?(?=$|[ .\[(])/i', $rest, $e)) {
            return null;
        }
        $titel = self::clean($e[1]);
        $folge = (int) $e[2];
        if ($titel === '' || mb_strlen($titel) < 2 || $folge < 1) {
            return null;
        }
        // Staffel steht manchmal im Beschreibungstext ("S1")
        $staffel = preg_match('/(?<![a-z0-9])s(\d{1,2})(?![a-z0-9])/i', $roh ?: $name, $s) ? (int) $s[1] : null;

        return ['type' => 'tv', 'title' => $titel, 'year' => null, 'season' => $staffel, 'episode' => $folge];
    }

    /** Normalisiert für Vergleiche: klein, nur Buchstaben und Ziffern. */
    public static function normalize(string $s): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s));
    }

    /** Ähnlichkeit zweier Titel in Prozent (0-100). */
    public static function similarity(string $a, string $b): float
    {
        $a = self::normalize($a);
        $b = self::normalize($b);
        if ($a === '' || $b === '') {
            return 0.0;
        }
        similar_text($a, $b, $pct);
        return $pct;
    }

    private static function clean(string $t): string
    {
        $t = preg_replace('/[\[\(][^\]\)]*[\]\)]/', ' ', $t);
        // Container- und Quellwörter am Ende ("... Himitsu 12 DVD")
        $t = (string) preg_replace('/[ ._-]+(dvd|bd|bdrip|dvdrip|mkv|mp4|avi|web|tv|raw|hi10p|hi10|8bit|10bit)$/i', '', $t);
        $t = trim(preg_replace('/\s+/', ' ', str_replace(['.', '_'], ' ', $t)), " -");
        $words = explode(' ', $t);
        while ($words && in_array(strtolower(end($words)), self::NOISE, true)) {
            array_pop($words);
        }
        return trim(implode(' ', $words), " -");
    }
}
