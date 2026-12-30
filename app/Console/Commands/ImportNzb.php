<?php
namespace App\Console\Commands;

use App\Services\NzbImport;
use Illuminate\Console\Command;

class ImportNzb extends Command
{
    protected $signature = 'indexer:import-nzb {pfad? : NZB-Datei oder Ordner (ohne Angabe: der Import-Ordner, eingelesene Dateien werden dort gelöscht)}';
    protected $description = 'Liest fertige NZB-Dateien als Releases ein';

    /** So lange muss eine Datei im Import-Ordner unverändert liegen: sonst wird sie vielleicht noch kopiert */
    private const RUHE_SEKUNDEN = 20;

    public function handle(NzbImport $import): int
    {
        $eigener = $this->argument('pfad');
        $pfad = $eigener ?? NzbImport::folder();
        if (!file_exists($pfad)) {
            $this->error("Gibt es nicht: $pfad");
            return self::FAILURE;
        }
        $zahl = NzbImport::ZAEHLER;
        foreach (self::files($pfad) as $datei) {
            if ($eigener === null && time() - (int) @filemtime($datei) < self::RUHE_SEKUNDEN) {
                continue;
            }
            [$ergebnis, $text] = $import->file($datei);
            $zahl[$ergebnis]++;
            $this->line(sprintf('%s: %s%s', $ergebnis, $ergebnis === NzbImport::FEHLER ? basename($datei) . ': ' : '', $text));
            if ($eigener === null) {
                $this->wegraeumen($datei, $pfad, $ergebnis);
            }
        }
        $this->info(NzbImport::summary($zahl));
        return self::SUCCESS;
    }

    /** @return list<string> alle .nzb unter dem Pfad, ohne den Unterordner "fehler" */
    public static function files(string $pfad): array
    {
        if (is_file($pfad)) {
            return [$pfad];
        }
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($pfad, \FilesystemIterator::SKIP_DOTS),
            fn ($f) => !($f->isDir() && $f->getFilename() === 'fehler')
        ), \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD);
        foreach ($it as $f) {
            if ($f->isFile() && strtolower($f->getExtension()) === 'nzb') {
                $out[] = $f->getPathname();
            }
        }
        sort($out);
        return $out;
    }

    private function wegraeumen(string $datei, string $ordner, string $ergebnis): void
    {
        if (!in_array($ergebnis, [NzbImport::FEHLER, NzbImport::GESPERRT], true)) {
            $ok = @unlink($datei);
        } else {
            @mkdir("$ordner/fehler", 02775);
            $ok = @rename($datei, "$ordner/fehler/" . basename($datei));
        }
        if (!$ok) {
            $this->warn('Lässt sich nicht wegräumen (Rechte prüfen): ' . $datei);
        }
    }
}
