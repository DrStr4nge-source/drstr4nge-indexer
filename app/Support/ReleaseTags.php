<?php
namespace App\Support;

/**
 * Macht aus einem Release-Namen kurze farbige Schilder:
 * German · DL · 1080p · BluRay · HDR · H265 · 5.1
 */
final class ReleaseTags
{
    /** Wort => [Anzeige, Art]. Die Art bestimmt die Farbe im Theme. */
    private const RULES = [
        // Sprache
        'german' => ['German', 'lang'], 'deutsch' => ['German', 'lang'], 'english' => ['English', 'lang'],
        'multi' => ['Multi', 'lang'], 'dl' => ['DL', 'lang'], 'ld' => ['LD', 'lang'], 'md' => ['MD', 'lang'],
        'subbed' => ['Subbed', 'lang'], 'dubbed' => ['Dubbed', 'lang'], 'omu' => ['OmU', 'lang'],
        // Ton
        'dts' => ['DTS', 'audio'], 'dtshd' => ['DTS-HD', 'audio'], 'ac3' => ['AC3', 'audio'], 'ac3d' => ['AC3', 'audio'],
        'eac3' => ['EAC3', 'audio'], 'aac' => ['AAC', 'audio'], 'truehd' => ['TrueHD', 'audio'], 'atmos' => ['Atmos', 'audio'],
        'flac' => ['FLAC', 'audio'], 'mp3' => ['MP3', 'audio'], 'dd' => ['DD', 'audio'], 'ddp' => ['DD+', 'audio'],
        // Auflösung
        '480p' => ['480p', 'res'], '576p' => ['576p', 'res'], '720p' => ['720p', 'res'],
        '1080p' => ['1080p', 'res'], '1080i' => ['1080i', 'res'], '2160p' => ['2160p', 'res'], '4320p' => ['4320p', 'res'],
        // Quelle
        'bluray' => ['BluRay', 'src'], 'bdrip' => ['BDRip', 'src'], 'brrip' => ['BRRip', 'src'], 'bdremux' => ['Remux', 'src'],
        'remux' => ['Remux', 'src'], 'web' => ['WEB', 'src'], 'webrip' => ['WEBRip', 'src'], 'webdl' => ['WEB-DL', 'src'],
        'hdtv' => ['HDTV', 'src'], 'tvrip' => ['TVRip', 'src'], 'dvdrip' => ['DVDRip', 'src'], 'dvd' => ['DVD', 'src'],
        'uhd' => ['UHD', 'src'], 'hdrip' => ['HDRip', 'src'],
        // Bild
        'hdr' => ['HDR', 'hdr'], 'hdr10' => ['HDR10', 'hdr'], 'dv' => ['DV', 'hdr'], 'dovi' => ['DV', 'hdr'],
        'sdr' => ['SDR', 'hdr'], 'imax' => ['IMAX', 'hdr'], '3d' => ['3D', 'hdr'],
        // Codec
        'x264' => ['H264', 'codec'], 'h264' => ['H264', 'codec'], 'avc' => ['H264', 'codec'],
        'x265' => ['H265', 'codec'], 'h265' => ['H265', 'codec'], 'hevc' => ['H265', 'codec'],
        'xvid' => ['XviD', 'codec'], 'divx' => ['DivX', 'codec'], 'av1' => ['AV1', 'codec'],
        // Hinweise
        'proper' => ['Proper', 'info'], 'repack' => ['Repack', 'info'], 'extended' => ['Extended', 'info'],
        'uncut' => ['Uncut', 'info'], 'unrated' => ['Unrated', 'info'], 'remastered' => ['Remastered', 'info'],
        'complete' => ['Complete', 'info'], 'internal' => ['internal', 'info'], 'docu' => ['Doku', 'info'],
    ];

    private const ORDER = ['lang', 'audio', 'res', 'src', 'hdr', 'codec', 'info'];

    /** @return list<array{text:string,kind:string}> */
    public static function of(string $name, int $max = 8): array
    {
        $s = mb_strtolower($name, 'UTF-8');
        // Nur echte Tonkanäle zusammenhalten (5.1, 7.1 ...), nicht jede Zahl mit Punkt
        $s = (string) preg_replace('/\b(2|5|6|7)\.(0|1|2)\b/', '$1~$2', $s);
        $s = (string) preg_replace('/\bh\.(?=26[45]\b)/', 'h', $s);       // h.264 => h264
        // Am Bindestrich wird gleich getrennt, darum die zusammengehörenden Begriffe vorher kleben.
        // Sonst wurde aus "WEB-DL" ein WEB und ein DL - und DL ist das Sprach-Schild (Dual Language).
        $s = (string) preg_replace('/\bweb[ ._-]{0,3}dl\b/', 'webdl', $s);
        $s = (string) preg_replace('/\bdts[ ._-]{0,3}hd([ ._-]{0,3}ma)?\b/', 'dtshd', $s);
        $worte = preg_split('/[^a-z0-9+~]+/', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $treffer = [];
        foreach ($worte as $w) {
            // "dd+5~1" oder "dts5~1": Ton und Kanäle in einem Wort
            if (preg_match('/^(dd\+?|ddp|dts|ac3|eac3|aac|truehd|atmos)(\d~\d)$/', $w, $m)) {
                self::add($treffer, $m[1]);
                $treffer[str_replace('~', '.', $m[2])] = ['text' => str_replace('~', '.', $m[2]), 'kind' => 'audio'];
                continue;
            }
            if (preg_match('/^\d~\d$/', $w)) {
                $k = str_replace('~', '.', $w);
                $treffer[$k] = ['text' => $k, 'kind' => 'audio'];
                continue;
            }
            self::add($treffer, $w);
        }

        $out = array_values($treffer);
        usort($out, fn ($a, $b) => array_search($a['kind'], self::ORDER, true) <=> array_search($b['kind'], self::ORDER, true));

        return array_slice($out, 0, $max);
    }

    /** Folge einer Serie aus dem Namen ("S02E11"), sonst null. */
    public static function episode(string $name): ?string
    {
        if (preg_match('/\bs(\d{1,2})[ ._-]?e(\d{1,3})\b/i', $name, $m)) {
            return sprintf('S%02dE%02d', (int) $m[1], (int) $m[2]);
        }
        if (preg_match('/\bs(\d{1,2})\b(?![ ._-]?e)/i', $name, $m)) {
            return 'Staffel ' . (int) $m[1];
        }
        return null;
    }

    private static function add(array &$treffer, string $wort): void
    {
        if (isset(self::RULES[$wort])) {
            [$text, $kind] = self::RULES[$wort];
            $treffer[$text] = ['text' => $text, 'kind' => $kind];
        }
    }
}
