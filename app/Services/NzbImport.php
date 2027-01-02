<?php
namespace App\Services;

use App\Models\Blacklist;
use App\Models\Newsgroup;
use App\Models\Release;
use App\Models\Upload;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Macht aus einer fertigen NZB-Datei ein Release. Für Posts, die sich aus den Kopfzeilen der Gruppe nicht zusammensetzen lassen. */
class NzbImport
{
    public const NEU = 'neu';
    public const DOPPELT = 'schon vorhanden';
    public const GESPERRT = 'blacklist';
    public const FEHLER = 'fehler';

    /** Ausgangsstand zum Mitzählen, in der Reihenfolge von summary() */
    public const ZAEHLER = [self::NEU => 0, self::DOPPELT => 0, self::GESPERRT => 0, self::FEHLER => 0];

    private const MAX_BYTES = 200 * 1048576;

    /** Mehr Artikel sprengen den Arbeitsspeicher (400.000 sind je nach Artikelgröße 100 bis 300 GB) */
    private const MAX_SEGMENTS = 400000;

    /** Über die Webseite ausgepackt höchstens so viel, im Import-Ordner mehr (NzbArchive::MAX_BYTES) */
    private const WEB_ARCHIVE_BYTES = 300 * 1048576;

    /** So lange liest die Webseite selbst ein, den Rest übernimmt der Zeitplan */
    public const WEB_SECONDS = 45;

    public function __construct(private ReleaseBuilder $builder)
    {
    }

    /** Ordner, aus dem der Zeitplan einliest. Wird bei Bedarf angelegt. */
    public static function folder(): string
    {
        $dir = rtrim((string) config('indexer.nzb_import_path'), '/');
        if (!is_dir($dir)) {
            @mkdir($dir, 02775, true);
        }
        return $dir;
    }

    /**
     * @param  string|null  $filename  Name der NZB-Datei, wenn sie unter anderem Namen liegt (Upload)
     * @param  User|null  $user  Uploader, dem der Upload angerechnet wird
     * @return array{0:string,1:string,2:?Release} [Ergebnis, Text, Release]
     */
    public function file(string $path, ?string $filename = null, ?User $user = null): array
    {
        $filename ??= basename($path);
        try {
            $res = $this->import($path, $filename);
        } catch (\RuntimeException $e) {
            // Auch Datenbankfehler sind RuntimeExceptions: deren Text ist lang und enthält die ganze Abfrage
            $res = [self::FEHLER, mb_substr($e->getMessage(), 0, 200), null];
        }
        return $this->note($filename, $res, $user);
    }

    /**
     * Archiv (ZIP, RAR) mit gesammelten NZB-Dateien einlesen.
     * @param  float|null  $until  Danach nichts mehr einlesen: der Rest kommt in die Warteschlange (Webseite darf nicht minutenlang hängen)
     * @param  callable|null  $each  fn (string $ergebnis, string $text, string $datei) je NZB
     * @return array{0:array<string,int>,1:int,2:bool} [Zähler, Anzahl in der Warteschlange, Archiv lesbar]
     */
    public function archive(string $path, string $filename, ?User $user = null, ?float $until = null, ?callable $each = null): array
    {
        $zahl = self::ZAEHLER;
        try {
            [$dir, $files] = NzbArchive::extract($path, $filename, sys_get_temp_dir(), $until === null ? NzbArchive::MAX_BYTES : self::WEB_ARCHIVE_BYTES);
        } catch (\RuntimeException $e) {
            $res = $this->note($filename, [self::FEHLER, mb_substr($e->getMessage(), 0, 200), null], $user);
            $each && $each($res[0], $res[1], $path);
            $zahl[self::FEHLER]++;
            return [$zahl, 0, false];
        }
        $later = 0;
        try {
            foreach ($files as $f) {
                if ($until !== null && microtime(true) >= $until && self::enqueue($f, basename($f), $user)) {
                    $later++;
                    continue;
                }
                $res = $this->file($f, null, $user);
                $zahl[$res[0]]++;
                $each && $each($res[0], $res[1], $f);
            }
        } finally {
            NzbArchive::delete($dir);
        }
        return [$zahl, $later, true];
    }

    /** Ordner für Dateien, die der Zeitplan noch einlesen soll: warteschlange/<User-ID, 0 = Admin>/<Zufall>/<Name>.nzb */
    public static function queue(): string
    {
        return self::folder() . '/warteschlange';
    }

    private static function enqueue(string $path, string $name, ?User $user): bool
    {
        $dir = self::queue() . '/' . ($user?->id ?? 0) . '/' . bin2hex(random_bytes(6));
        return @mkdir($dir, 0775, true) && @rename($path, "$dir/$name");
    }

    /** Ergebnis festhalten: Liste im Admin, und beim Uploader seine eigene */
    private function note(string $filename, array $res, ?User $user): array
    {
        $last = (array) Cache::get('nzb-import.last', []);
        array_unshift($last, ['zeit' => time(), 'datei' => mb_substr(SubjectParser::utf8($filename), 0, 200), 'ergebnis' => $res[0], 'text' => $res[1], 'von' => $user?->name]);
        Cache::forever('nzb-import.last', array_slice($last, 0, 50));
        if ($user) {
            // Zählt nur, wenn wirklich ein neues Release zu sehen ist. Sonst hielte eine leere NZB im Jahr den Status.
            $counts = $res[0] === self::NEU && Release::visible()->whereKey($res[2]->id)->exists();
            Upload::create(['user_id' => $user->id, 'release_id' => $res[2]?->id, 'file' => mb_substr(SubjectParser::utf8($filename), 0, 255),
                'result' => $res[0], 'text' => mb_substr($res[1], 0, 600), 'counts' => $counts]);
            if ($counts && $user->uploader_warned_at) {
                $user->forceFill(['uploader_warned_at' => null])->save();
            }
        }
        return $res;
    }

    /** Hochgeladene Dateien aus dem Formularfeld "nzb" einlesen. Liefert die Zusammenfassung. */
    public function uploaded(Request $request, ?User $user = null): string
    {
        $request->validate(['nzb' => 'required|array', 'nzb.*' => 'required|file'], [
            'nzb.required' => 'Bitte mindestens eine Datei auswählen.',
            'nzb.*.uploaded' => 'Eine Datei ist zu groß für den Upload.',
        ]);
        $zahl = self::ZAEHLER;
        $later = 0;
        $until = microtime(true) + self::WEB_SECONDS;
        foreach ($request->file('nzb') as $f) {
            [$path, $name] = [$f->getRealPath(), $f->getClientOriginalName()];
            if (NzbArchive::kind($path) === null) {
                $zahl[$this->file($path, $name, $user)[0]]++;
                continue;
            }
            [$z, $l] = $this->archive($path, $name, $user, $until);
            $later += $l;
            foreach ($z as $k => $n) {
                $zahl[$k] += $n;
            }
        }
        // Nach der Antwort an den Browser: Der Uploader wartet nicht auf die Cover
        app()->terminating(fn () => self::showNow($zahl[self::NEU]));
        return self::summary($zahl) . ($later ? " Weitere $later werden in den nächsten Minuten eingelesen." : '');
    }

    public static function summary(array $zahl): string
    {
        return sprintf('%d neu, %d schon vorhanden, %d von der Blacklist gesperrt, %d Fehler.', ...array_values($zahl));
    }

    private function import(string $path, string $filename): array
    {
        $nzb = self::read($path);
        [$name, $namePassword] = self::nameFrom($filename);
        if (!SubjectParser::meaningful($name) && SubjectParser::meaningful($nzb['name'])) {
            $name = $nzb['name'];
        }
        if ($name === '') {
            throw new \RuntimeException('Die Datei hat keinen Namen.');
        }
        $password = $nzb['password'] ?? $namePassword;
        if ($password !== null && mb_strlen($password) > 255) {
            throw new \RuntimeException('Das Passwort in der NZB ist zu lang.');
        }

        $ids = [];
        $have = $total = $size = 0;
        foreach ($nzb['files'] as $f) {
            $have += count($f['segs']);
            $total += $f['total'];
            foreach ($f['segs'] as $s) {
                $ids[] = $s['id'];
                $size += $s['bytes'];
            }
        }
        sort($ids);
        $guid = sha1('nzb|' . implode('|', $ids)); // gleiche Artikel = gleiches Release, egal wie die Datei heißt

        // Schon eingelesen, oder der Crawler hat dasselbe Release selbst gefunden (gleicher Name, Größe auf 2 % gleich)
        $old = Release::where('guid', $guid)->lite()->first()
            ?? Release::visible()->where('name', $name)->whereBetween('size', [(int) ($size * 0.98), (int) ($size * 1.02)])->lite()->first();
        if ($old) {
            return [self::DOPPELT, $old->name, $old];
        }

        // Alles, was angenommen wird, ist sofort zu sehen. Was nicht zu sehen wäre, wird mit Grund abgelehnt.
        if (!SubjectParser::meaningful($name)) {
            throw new \RuntimeException('Kein lesbarer Name. Bitte die NZB-Datei nach dem Release benennen.');
        }
        if (Blacklist::matches($nzb['poster'], $name)) {
            return [self::GESPERRT, $name, null];
        }
        $completion = min(100, (int) floor($have / $total * 100));
        if ($completion < (int) config('indexer.min_completion')) {
            throw new \RuntimeException("Die NZB ist unvollständig: $completion %.");
        }
        $rel = new Release([
            'guid' => $guid,
            'newsgroup_id' => $this->group($nzb['groups'])->id,
            'name' => mb_substr($name, 0, 500),
            'poster' => mb_substr($nzb['poster'], 0, 255),
            'size' => $size,
            'completion' => $completion,
            'files' => $nzb['files'],
            'files_expected' => count($nzb['files']),
            'posted_at' => now(),   // danach sortieren Startseite, Suche und RSS: neu hochgeladen = ganz oben
            'nzb_date' => Carbon::createFromTimestamp($nzb['date'] > 0 ? min(time(), $nzb['date']) : time()),
            'obfuscated' => false,
            'status' => 'ok',
            'nzb_password' => $password,
            // Mit Passwort gibt es nichts mehr zu prüfen. Sonst sucht indexer:inspect nach Verschlüsselung.
            'inspected' => $password !== null,
        ]);
        $this->builder->classify($rel);
        if ($rel->status !== 'ok') {
            throw new \RuntimeException('Abgelehnt: nur ausführbare Dateien oder ein Spam-Wort im Namen.');
        }
        $rel->save();
        return [self::NEU, $rel->name, $rel];
    }

    /** Startseite auffrischen und Cover holen, statt auf den Zeitplan (alle 30 Minuten) zu warten. */
    public static function showNow(int $new): void
    {
        if ($new < 1) {
            return;
        }
        $keys = ['home.zahlen.v2', 'home.movies.v2', 'home.shows.v2'];
        array_map(Cache::forget(...), $keys);
        try {
            \Illuminate\Support\Facades\Artisan::call('indexer:metadata', ['--limit' => min(200, $new), '--details' => 0]);
            array_map(Cache::forget(...), $keys);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Cover nach dem NZB-Import nicht geholt: ' . $e->getMessage()); // der Zeitplan holt es nach
        }
    }

    /** Erste Gruppe, die der Indexer kennt. Sonst als entfernte Gruppe anlegen: Name für die NZB, aber kein Crawl. */
    private function group(array $names): Newsgroup
    {
        return Newsgroup::whereIn('name', $names)->orderBy('removed')->first()
            ?? Newsgroup::firstOrCreate(['name' => $names[0]], ['active' => false, 'removed' => true]);
    }

    /** "Film.2026-GRP (1).nzb" => "Film.2026-GRP", "Film{{geheim}}.nzb" => ["Film", "geheim"] (Schreibweise von SABnzbd) */
    public static function nameFrom(string $filename): array
    {
        $n = trim((string) preg_replace('/\.nzb$/i', '', trim(SubjectParser::utf8($filename))));
        $n = (string) preg_replace('/(\s*\(\d{1,2}\)|_\d{1,2}_)$/', '', $n); // Zähler vom Browser bei doppeltem Download
        $password = null;
        if (preg_match('/\{\{(.+)\}\}$/', $n, $m)) {
            $password = $m[1];
            $n = substr($n, 0, -strlen($m[0]));
        }
        $n = (string) preg_replace('/\.(mkv|mp4|avi|rar|par2|7z|zip)$/i', '', trim($n));
        return [trim($n), $password];
    }

    /**
     * Liest eine NZB Stück für Stück (nie die ganze Datei als Baum im Speicher).
     * @return array{name:?string,password:?string,poster:string,date:int,groups:list<string>,files:array}
     */
    public static function read(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException('Datei nicht lesbar.');
        }
        if (filesize($path) > self::MAX_BYTES) {
            throw new \RuntimeException('Datei ist größer als 200 MB.');
        }
        $out = ['name' => null, 'password' => null, 'poster' => '', 'date' => 0, 'groups' => [], 'files' => []];
        $file = $segs = null;
        $subject = '';
        $count = 0;
        $before = libxml_use_internal_errors(true);
        $x = new \XMLReader();
        try {
            // Ohne LIBXML_NOENT/DTDLOAD: fremde Dateien und Adressen aus der NZB werden nie geladen
            if (!$x->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new \RuntimeException('Datei nicht lesbar.');
            }
            while ($x->read()) {
                if ($x->nodeType === \XMLReader::END_ELEMENT && $x->localName === 'file' && $segs !== null) {
                    self::addFile($out['files'], $subject, $segs);
                    $segs = null;
                    continue;
                }
                if ($x->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                switch ($x->localName) {
                    case 'meta':
                        $type = strtolower((string) $x->getAttribute('type'));
                        $value = trim($x->readString());
                        if ($type === 'password' && $value !== '') {
                            $out['password'] ??= $value;
                        } elseif (in_array($type, ['title', 'name'], true) && $value !== '') {
                            $out['name'] ??= SubjectParser::utf8($value);
                        }
                        break;
                    case 'file':
                        $segs = $x->isEmptyElement ? null : [];
                        $subject = SubjectParser::utf8((string) $x->getAttribute('subject'));
                        $out['poster'] = $out['poster'] ?: SubjectParser::utf8((string) $x->getAttribute('poster'));
                        $out['date'] = max($out['date'], (int) $x->getAttribute('date'));
                        break;
                    case 'group':
                        $g = trim($x->readString());
                        if (strlen($g) <= 255 && preg_match('/^[A-Za-z0-9][A-Za-z0-9.+_\-]*$/D', $g) && !in_array($g, $out['groups'], true)) {
                            $out['groups'][] = $g;
                        }
                        break;
                    case 'segment':
                        $id = trim($x->readString(), "<> \t\r\n");
                        $nr = (int) $x->getAttribute('number');
                        if (++$count > self::MAX_SEGMENTS) {
                            throw new \RuntimeException('Die NZB hat zu viele Artikel (höchstens ' . number_format(self::MAX_SEGMENTS, 0, ',', '.') . ').');
                        }
                        if ($segs !== null && $nr > 0 && $nr <= 1000000 && preg_match('/^[^\s<>]{3,250}$/D', $id)) {
                            $segs[$nr] = ['id' => $id, 'bytes' => max(0, (int) $x->getAttribute('bytes'))];
                        }
                        break;
                }
            }
            // Abgebrochener Download oder gar kein XML: lieber gar nicht einlesen als ein halbes Release
            foreach (libxml_get_errors() as $e) {
                if ($e->level === LIBXML_ERR_FATAL) {
                    throw new \RuntimeException('Keine gültige NZB (Zeile ' . $e->line . ').');
                }
            }
        } finally {
            $x->close();
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
        if (!$out['files']) {
            throw new \RuntimeException('Die NZB enthält keine Artikel.');
        }
        if (!$out['groups']) {
            throw new \RuntimeException('Die NZB nennt keine Newsgroup.');
        }
        return $out;
    }

    private static function addFile(array &$files, string $subject, array $segs): void
    {
        if (!$segs) {
            return;
        }
        $p = SubjectParser::parse($subject);
        if ($p) {
            $name = $p['file'];
        } else {
            // Ohne Teilezähler: Text in Anführungszeichen, sonst der ganze Betreff
            $name = preg_match('/"([^"]+)"/', $subject, $m) ? $m[1] : (string) preg_replace('/\s*\byEnc\b.*$|\s*\(\d+\/\d+\)\s*$/i', '', $subject);
        }
        $name = $base = mb_substr(trim($name) ?: 'datei', 0, 240);
        for ($i = 2; isset($files[$name]); $i++) {
            $name = "$base ($i)";
        }
        ksort($segs);
        $files[$name] = ['total' => max(count($segs), array_key_last($segs), (int) ($p['parts'] ?? 0)), 'segs' => $segs];
    }
}
