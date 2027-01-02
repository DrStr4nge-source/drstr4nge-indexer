<?php
namespace App\Services;

use Symfony\Component\Process\Process;

/** Packt gesammelte NZB-Dateien aus ZIP (PHP) und RAR (bsdtar) aus. Nur .nzb, alles andere im Archiv bleibt liegen. */
class NzbArchive
{
    /** Schutz vor Archiven, die beim Auspacken die Platte füllen */
    public const MAX_FILES = 2000;
    public const MAX_BYTES = 1024 * 1048576;
    private const SECONDS = 120;

    /** zip, rar oder null (keins von beiden). Am Inhalt erkannt, nicht am Namen. */
    public static function kind(string $path): ?string
    {
        $head = (string) @file_get_contents($path, false, null, 0, 8);
        return match (true) {
            str_starts_with($head, "PK\x03\x04"), str_starts_with($head, "PK\x05\x06") => 'zip',
            str_starts_with($head, "Rar!\x1a\x07") => 'rar',
            default => null,
        };
    }

    /**
     * Auspacken in einen neuen Ordner unter $base.
     * @return array{0:string,1:list<string>} [Ordner (nach Gebrauch löschen), Pfade der NZB-Dateien]
     */
    public static function extract(string $path, string $filename, string $base, int $maxBytes = self::MAX_BYTES): array
    {
        if (preg_match('/\.part\d+\.rar$/i', $filename)) {
            throw new \RuntimeException('Geteilte RAR-Archive gehen nicht. Bitte als ein Archiv packen.');
        }
        // Reste abgebrochener Läufe wegräumen
        foreach (glob("$base/nzb-aus-*", GLOB_ONLYDIR) ?: [] as $alt) {
            if ((int) @filemtime($alt) < time() - 7200) {
                self::delete($alt);
            }
        }
        $dir = $base . '/nzb-aus-' . bin2hex(random_bytes(8));
        if (!@mkdir($dir, 0700, true)) {
            throw new \RuntimeException('Der Ordner zum Auspacken lässt sich nicht anlegen.');
        }
        try {
            self::kind($path) === 'zip' ? self::zip($path, $dir, $maxBytes) : self::rar($path, $dir, $maxBytes);
            $files = self::found($dir);
            if (!$files) {
                throw new \RuntimeException('Im Archiv ist keine NZB-Datei.');
            }
            if (count($files) > self::MAX_FILES) {
                throw new \RuntimeException('Zu viele Dateien im Archiv (höchstens ' . self::MAX_FILES . ').');
            }
            return [$dir, $files];
        } catch (\Throwable $e) {
            self::delete($dir);
            throw $e;
        }
    }

    public static function delete(string $dir): void
    {
        (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($dir);
    }

    private static function zip(string $path, string $dir, int $maxBytes): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Das ZIP-Archiv ist beschädigt.');
        }
        try {
            $sum = $n = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                // Nur den Dateinamen nehmen, nie den Pfad aus dem Archiv ("../../.env")
                $name = basename(str_replace('\\', '/', (string) $zip->getNameIndex($i)));
                if (!self::wanted($name)) {
                    continue;
                }
                if (++$n > self::MAX_FILES) {
                    throw new \RuntimeException('Zu viele Dateien im Archiv (höchstens ' . self::MAX_FILES . ').');
                }
                $in = $zip->getStreamIndex($i);
                if (!$in) {
                    throw new \RuntimeException('Das Archiv ist beschädigt oder mit einem Passwort geschützt.');
                }
                mkdir("$dir/$i", 0700); // eigener Ordner: gleiche Namen aus verschiedenen Unterordnern überschreiben sich nicht
                $out = @fopen("$dir/$i/" . self::shorten($name), 'wb') ?: throw new \RuntimeException('Auspacken nicht möglich (Platte voll?).');
                // Selbst mitzählen: Die Größenangabe im Archiv kann gelogen sein
                while (!feof($in)) {
                    $data = fread($in, 1 << 20);
                    if ($data === false) {
                        break;
                    }
                    $sum += strlen($data);
                    if ($sum > $maxBytes) {
                        throw new \RuntimeException('Das Archiv ist ausgepackt zu groß.');
                    }
                    fwrite($out, $data);
                }
                fclose($in);
                fclose($out);
            }
        } finally {
            $zip->close();
        }
    }

    private static function rar(string $path, string $dir, int $maxBytes): void
    {
        $p = new Process(['bsdtar', '-xf', $path, '-C', $dir, '--no-same-owner', '--no-same-permissions', '--include', '*.[nN][zZ][bB]'],
            null, ['LC_ALL' => 'C.UTF-8', 'PATH' => '/usr/local/bin:/usr/bin:/bin'], null, self::SECONDS);
        try {
            $p->start();
            while ($p->isRunning()) {
                $p->checkTimeout();
                if (self::size($dir) > $maxBytes) {
                    $p->stop(0);
                    throw new \RuntimeException('Das Archiv ist ausgepackt zu groß.');
                }
                usleep(50000);
            }
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException) {
            throw new \RuntimeException('Auspacken dauert zu lange.');
        }
        if ($p->getExitCode() === 127) {
            throw new \RuntimeException('RAR geht auf diesem Server noch nicht: Das Programm bsdtar fehlt (apt install libarchive-tools).');
        }
        if (self::size($dir) > $maxBytes) {
            throw new \RuntimeException('Das Archiv ist ausgepackt zu groß.');
        }
        if (!$p->isSuccessful()) {
            throw new \RuntimeException(str_contains($p->getErrorOutput(), 'Not found in archive') && !str_contains($p->getErrorOutput(), 'ncrypt')
                ? 'Im Archiv ist keine NZB-Datei.' : 'Das Archiv ist beschädigt oder mit einem Passwort geschützt.');
        }
    }

    private static function size(string $dir): int
    {
        $sum = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD) as $f) {
            $sum += $f->isLink() ? 0 : (int) @filesize($f->getPathname());
            clearstatcache(true, $f->getPathname());
        }
        return $sum;
    }

    /** @return list<string> */
    private static function found(string $dir): array
    {
        $out = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD) as $f) {
            // Verknüpfungen könnten auf Dateien des Servers zeigen
            if (!$f->isLink() && $f->isFile() && self::wanted($f->getFilename())) {
                $out[] = $f->getPathname();
            }
        }
        natcasesort($out);
        return array_values($out);
    }

    /** Punkt am Anfang: Beifang vom Mac ("__MACOSX/._Name.nzb") */
    private static function wanted(string $name): bool
    {
        return $name !== '' && $name[0] !== '.' && preg_match('/\.nzb$/i', $name) === 1;
    }

    private static function shorten(string $name): string
    {
        $name = str_replace("\0", '', $name);
        return strlen($name) <= 250 ? $name : mb_strcut(substr($name, 0, -4), 0, 240) . '.nzb';
    }
}
