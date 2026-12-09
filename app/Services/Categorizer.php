<?php
namespace App\Services;

/** Erkennt die Newznab-Kategorie aus Release-Name und Dateiendungen. Reine PHP-Klasse. */
class Categorizer
{
    /** Bei geänderten Regeln erhöhen: indexer:recategorize --if-changed ordnet dann alle Releases einmal neu ein */
    public const VERSION = 7;   // bei Regeländerungen hochzählen: ordnet vorhandene Releases neu ein

    private const NOT = '(?<![a-z0-9])';
    private const END = '(?![a-z0-9])';

    /**
     * Video-Merkmale: Auflösung, Codec oder Quelle. EINE Liste für alle Stellen.
     *
     * Vorher gab es zwei getrennte Listen (Musik-Abgrenzung und Film-Qualität), die auseinandergelaufen
     * sind. In beiden fehlten: Auflösungen ausser 720/1080/2160 (z.B. 576p), der Codec AVC, und "WEB - DL"
     * mit Leerzeichen um den Bindestrich - web-?dl passte nur auf "WEB-DL"/"WEBDL". Ein deutscher Film wie
     * "Titel.2004.German.AAC.576p.WEB - DL.AVC - Gruppe" hatte damit kein einziges erkanntes Video-Merkmal
     * und landete wegen "AAC" in Audio/MP3.
     *
     * Bewusst NICHT drin: ein blosses "WEB". Musik-Releases heissen oft "Artist-Album-WEB-2024-GRP";
     * stünde WEB hier, wäre das kein Musik-Release mehr.
     */
    private const VIDEO = self::NOT . '\d{3,4}[pi]' . self::END          // 480p, 576p, 720p, 1080i, 2160p ...
        . '|x26[45]|h\.?26[45]|hevc|' . self::NOT . 'avc' . self::END . '|av1|xvid|divx|vp9'
        . '|bluray|blu-?ray|bdrip|brrip|' . self::NOT . 'web[ ._-]*-[ ._-]*dl' . self::END   // WEB-DL, WEB.DL, "WEB - DL"
        . '|webdl|webrip|dvdrip|dvdscr|dvdr|hdtv|hdrip|remux|hdcam|telesync';

    private const AUDIO_LOSSLESS = ['flac', 'ape', 'wv'];
    private const AUDIO = ['mp3', 'm4a', 'ogg', 'aac', 'wav', 'opus', 'wma'];
    private const BOOKS = ['epub', 'mobi', 'azw3', 'azw', 'fb2', 'lit', 'djvu', 'pdf'];
    private const COMICS = ['cbr', 'cbz'];
    private const IGNORE = ['nfo', 'par2', 'sfv', 'nzb', 'txt', 'jpg', 'jpeg', 'png', 'url', 'srr', 'srs'];

    /** Regeln aus dem Admin (Admin > Kategorien), gesetzt von CustomCategories::apply(): id => [parent, words, not] */
    private static array $custom = [];
    private static array $compiled = [];

    public static function setCustomRules(array $rules): void
    {
        self::$custom = $rules;
        self::$compiled = [];
        foreach ($rules as $id => $r) {
            self::$compiled[$id] = [
                'parent' => $r['parent'] ?? null,
                'yes' => self::wordsRegex((array) ($r['words'] ?? [])),
                'no' => self::wordsRegex((array) ($r['not'] ?? [])),
                'only' => isset($r['only']) && $r['only'] !== null ? (int) $r['only'] : null,
            ];
        }
    }

    public static function customRules(): array
    {
        return self::$custom;
    }

    /** Suchwörter als ein Ausdruck: ganzes Wort, Groß/klein egal, Leerzeichen passen auch auf . _ - */
    public static function wordsRegex(array $words): ?string
    {
        $parts = [];
        foreach ($words as $w) {
            $w = trim((string) $w);
            if ($w === '') {
                continue;
            }
            $parts[] = implode('[\s._-]+', array_map(fn ($x) => preg_quote($x, '/'), preg_split('/[\s._-]+/', $w)));
        }
        return $parts ? '/' . self::NOT . '(' . implode('|', $parts) . ')' . self::END . '/iu' : null;
    }

    private static function customMatch(array $r, string $name): bool
    {
        return $r['yes'] !== null && preg_match($r['yes'], $name) && ($r['no'] === null || !preg_match($r['no'], $name));
    }

    /** "Nur aus": passt die Standard-Kategorie? Eine Hauptkategorie als Ziel deckt ihre Unterkategorien mit ab. */
    private static function onlyOk(?int $only, int $cat): bool
    {
        if ($only === null) {
            return true;
        }
        return $only % 1000 === 0 ? intdiv($cat, 1000) * 1000 === $only : $cat === $only;
    }

    /**
     * Kategorie erkennen. Zuerst eigene Hauptkategorien aus dem Admin (ohne "Nur aus"), dann die eingebauten Regeln,
     * danach eigene Hauptkategorien mit "Nur aus" und eigene Unterkategorien: die greifen nur, wenn das Release
     * ohnehin in ihre Hauptkategorie fällt (z.B. "Movies/3D" nur für Filme) und, falls gesetzt, in die "Nur aus"-Kategorie
     * (z.B. "TV/Anime German" nur aus TV/Anime).
     */
    public static function detect(string $name, array $files = []): int
    {
        foreach (self::$compiled as $id => $r) {
            if ($r['parent'] === null && $r['only'] === null && self::customMatch($r, $name)) {
                foreach (self::$compiled as $sid => $sr) {   // passt auch eine ihrer Unterkategorien?
                    if ($sr['parent'] !== null && (int) $sr['parent'] === (int) $id && self::customMatch($sr, $name)) {
                        return (int) $sid;
                    }
                }
                return (int) $id;
            }
        }
        $cat = self::detectBuiltin($name, $files);
        if (self::$compiled) {
            $main = intdiv($cat, 1000) * 1000;
            foreach (self::$compiled as $id => $r) {   // Unterkategorien, zuerst die mit "Nur aus" (genauer)
                if ($r['parent'] !== null && $r['only'] !== null && (int) $r['parent'] === $main && self::onlyOk($r['only'], $cat) && self::customMatch($r, $name)) {
                    return (int) $id;
                }
            }
            foreach (self::$compiled as $id => $r) {
                if ($r['parent'] !== null && $r['only'] === null && (int) $r['parent'] === $main && self::customMatch($r, $name)) {
                    return (int) $id;
                }
            }
            foreach (self::$compiled as $id => $r) {   // eigene Hauptkategorien mit "Nur aus"
                if ($r['parent'] === null && $r['only'] !== null && self::onlyOk($r['only'], $cat) && self::customMatch($r, $name)) {
                    foreach (self::$compiled as $sid => $sr) {
                        if ($sr['parent'] !== null && (int) $sr['parent'] === (int) $id && self::customMatch($sr, $name)) {
                            return (int) $sid;
                        }
                    }
                    return (int) $id;
                }
            }
        }
        return $cat;
    }

    private static function detectBuiltin(string $name, array $files = []): int
    {
        $exts = [];
        foreach ($files as $f) {
            $e = strtolower(pathinfo((string) $f, PATHINFO_EXTENSION));
            if ($e !== '' && !in_array($e, self::IGNORE, true)) {
                $exts[$e] = true;
            }
        }
        $exts = array_keys($exts);

        // XXX. Genau "xXx" ist die Filmreihe mit Vin Diesel; echte Erwachsenen-Releases
        // schreiben XXX gross. Darum diese eine Schreibweise ausnehmen.
        if (preg_match('/' . self::NOT . 'xxx' . self::END . '/i', $name)
            && !preg_match('/' . self::NOT . 'xXx' . self::END . '/', $name)) {
            return 6000;
        }

        // Dateiendungen sind das zuverlässigste Signal für Audio und Bücher
        if ($exts) {
            if (!array_diff($exts, array_merge(self::AUDIO, self::AUDIO_LOSSLESS, ['m4b']))) {
                if (preg_match('/audiobook/i', $name) || in_array('m4b', $exts, true)) {
                    return 3030;
                }
                return array_intersect($exts, self::AUDIO_LOSSLESS) ? 3040 : (in_array('mp3', $exts, true) ? 3010 : 3000);
            }
            if (!array_diff($exts, self::COMICS)) {
                return 7030;
            }
            if (!array_diff($exts, array_merge(self::BOOKS, self::COMICS))) {
                return 7020;
            }
        }

        // Doku (vor Film/Serie): immer TV/Doku
        if (preg_match('/' . self::NOT . '(doku|dokus|dokumentation|dokumentarfilm|documentary|docu|reportage)' . self::END . '/i', $name)) {
            return 5080;
        }

        // Musik am Namen erkennen, wenn keine Dateiliste da ist (…-FLAC-2024-GRP, …-MP3-GRP)
        $video = '/' . self::VIDEO . '|' . self::NOT . '(s\d{1,2}e\d{1,3}|complete)' . self::END . '/i';
        if (!preg_match($video, $name)) {
            if (preg_match('/' . self::NOT . '(hoerbuch|hörbuch|audiobook|hoerspiel|hörspiel)' . self::END . '/i', $name)) {
                return 3030;
            }
            if (preg_match('/' . self::NOT . '(flac|ape|wavpack|dsd|vinyl|24bit)' . self::END . '/i', $name)) {
                return 3040;
            }
            if (preg_match('/' . self::NOT . '(mp3|cbr|vbr|m4a|aac|opus)' . self::END . '/i', $name)) {
                return 3010;
            }
        }

        $uhd = (bool) preg_match('/2160p|' . self::NOT . '4k' . self::END . '|' . self::NOT . 'uhd' . self::END . '/i', $name);
        $hd = (bool) preg_match('/' . self::NOT . '(720|1080)[pi]' . self::END . '/i', $name);

        // Anime: Wort "anime", bekannte Gruppen oder P2P-Name ([Gruppe] + Dual-/Multi-Audio, Japanese, OmU) mit Video-Merkmal.
        // Mit Jahr oder "Movie" und ohne Folge/Staffel = Anime-Film, sonst Anime-Serie.
        if (self::isAnime($name)) {
            return self::animeMovie($name) ? 2100 : 5070;
        }

        // Sport auch ohne Folgen-Nummer. Klare Kürzel reichen, mehrdeutige (F1, DTM, WRC) brauchen ein Sport-Wort,
        // damit "F1.Der.Film.2025...BluRay" ein Film bleibt.
        $sportKlar = '/' . self::NOT . '(ufc|wwe|aew|nfl|nba|nhl|mlb|motogp|bundesliga|champions[ ._-]?league|premier[ ._-]?league|darts|olympia|olympics)' . self::END . '/i';
        $sportKurz = '/' . self::NOT . '(f1|formula[ ._-]?1|formel[ ._-]?1|dtm|wrc|nascar|indycar|boxing|boxen|tennis|golf)' . self::END . '/i';
        $sportWort = '/' . self::NOT . '(rennen|race|quali|qualifying|grand[ ._-]?prix|grosser[ ._-]?preis|gp|spieltag|matchday|highlights|vorberichte|analysen|live|saison|runde|training|sprint|pole|weltmeisterschaft|wm|em|liga|pokal|cup|finale|halbfinale|viertelfinale|fight[ ._-]?night|undercard|prelims|main[ ._-]?event|titelkampf)' . self::END . '/i';
        if (preg_match($sportKlar, $name) || (preg_match($sportKurz, $name) && preg_match($sportWort, $name))) {
            return 5060;
        }

        $uhd = (bool) preg_match('/2160p|' . self::NOT . '4k' . self::END . '|' . self::NOT . 'uhd' . self::END . '/i', $name);
        $hd = (bool) preg_match('/' . self::NOT . '(720|1080)[pi]' . self::END . '/i', $name);

        // Anime: Wort "anime", bekannte Gruppen oder P2P-Name ([Gruppe] + Dual-/Multi-Audio, Japanese, OmU) mit Video-Merkmal.
        // Mit Jahr oder "Movie" und ohne Folge/Staffel = Anime-Film, sonst Anime-Serie.
        if (self::isAnime($name)) {
            return self::animeMovie($name) ? 2100 : 5070;
        }

        // TV
        $tv = '/' . self::NOT . 's\d{1,2}[ ._-]?e\d{1,3}' . self::END
            . '|' . self::NOT . '\d{1,2}x\d{2,3}' . self::END
            . '|' . self::NOT . '(season|staffel)[ ._]?\d{1,2}' . self::END
            . '|' . self::NOT . 's\d{1,2}' . self::END
            . '|' . self::NOT . '(19|20)\d{2}[ ._-]\d{2}[ ._-]\d{2}' . self::END . '/i';
        if (preg_match($tv, $name)) {
            if (preg_match($sportKlar, $name) || (preg_match($sportKurz, $name) && preg_match($sportWort, $name))) {
                return 5060;
            }
            return $uhd ? 5045 : ($hd ? 5040 : 5030);
        }

        // Filme: Jahr + Qualitäts-Token
        $quality = '/' . self::VIDEO . '|' . self::NOT . 'cam' . self::END . '/i';
        if (preg_match($quality, $name)) {
            // Jahr ist der sichere Fall; ohne Jahr reicht ein Video-Merkmal, sonst landen TV-Filme unter "Sonstiges"
            if ($uhd) {
                return 2045;
            }
            if (preg_match('/blu-?ray/i', $name) && preg_match('/complete|untouched/i', $name)) {
                return 2050;
            }
            return $hd ? 2040 : 2030;
        }

        // Konsolen
        $console = [
            'ps3' => 1080, 'ps4' => 1180, 'xbox360' => 1050, 'xbox' => 1040, 'wii' => 1030,
            'ps5' => 1000, 'nsw' => 1000, 'switch' => 1000, 'wiiu' => 1030, 'xboxone' => 1040,
        ];
        foreach ($console as $tok => $id) {
            if (preg_match('/' . self::NOT . $tok . self::END . '/i', $name)) {
                return $id;
            }
        }

        // PC-Spiele (nur wenn es kein Video ist: "Christmas.at.the.Plaza...1080p" ist ein Film, keine Spiele-Gruppe)
        if (!preg_match($video, $name) && preg_match('/' . self::NOT . '(codex|skidrow|plaza|reloaded|fitgirl|dodi|gog|razor1911|flt|tenoke|empress)' . self::END . '/i', $name)) {
            return 4050;
        }

        // PC allgemein
        if (preg_match('/' . self::NOT . '(macos|osx)' . self::END . '/i', $name)) {
            return 4030;
        }
        if (!preg_match($video, $name) && preg_match('/' . self::NOT . 'iso' . self::END . '/i', $name)) {
            return 4020;
        }
        if (!preg_match($video, $name) && preg_match('/keygen|cracked|' . self::NOT . 'crack' . self::END . '|' . self::NOT . 'patch' . self::END . '|portable|activat|adobe|photoshop|' . self::NOT . '(x64|x86)' . self::END . '/i', $name)) {
            return 4010;
        }

        return 7000;
    }

    public static function isAnime(string $name): bool
    {
        if (preg_match('/anime|\[(horriblesubs|subsplease|erai-raws|judas|ember|asw)\]/i', $name)) {
            return true;
        }
        // Dieselbe Liste wie überall (1.35.0): hier fehlten sonst 576p, AVC, XviD und "WEB - DL"
        $video = '/' . self::VIDEO . '|' . self::NOT . 'bd' . self::END . '/i';
        if (!preg_match($video, $name)) {
            return false;
        }
        $marks = 'dual\W{0,3}audio|multi\W{0,3}audio|japanese|gersub|engsub|' . self::NOT . '(omu|omeu)' . self::END;
        // Fansub-Schreibweise: "[Gruppe]Name ... [720p][1714697C]" (Gruppe vorne, CRC32-Prüfsumme in Klammern)
        if (preg_match('/^\[[^\]]+\]/', $name) && preg_match('/\[[0-9A-F]{8}\]/i', $name)) {
            return true;
        }
        return (preg_match('/^\[[^\]]+\]/', $name) && preg_match('/' . $marks . '/i', $name))
            || preg_match('/dual\W{0,3}audio.*(japanese|multi\W{0,3}sub)/i', $name);
    }

    private static function animeMovie(string $name): bool
    {
        $episode = '/' . self::NOT . 's\d{1,2}([ ._-]?e\d{1,3})?' . self::END . '|' . self::NOT . '(season|staffel)|' . self::NOT . 'e\d{2,3}' . self::END
            . '| - \d{1,4}( |$|v\d)|' . self::NOT . '\d{1,3}[ ._-]?(-|~)[ ._-]?\d{1,3}' . self::END . '|batch|complete series/i';
        if (preg_match($episode, $name)) {
            return false;
        }
        return (bool) preg_match('/' . self::NOT . '(19|20)\d{2}' . self::END . '|movie|film|gekijouban/i', $name);
    }
}
