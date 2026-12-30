<?php
namespace App\Console\Commands;

use App\Models\User;
use App\Services\NzbArchive;
use App\Services\NzbImport;
use Illuminate\Console\Command;

class ImportNzb extends Command
{
    protected $signature = 'indexer:import-nzb {pfad? : NZB-Datei, Archiv (ZIP, RAR) oder Ordner (ohne Angabe: der Import-Ordner, eingelesene Dateien werden dort gelöscht)}';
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
            if (NzbArchive::kind($datei) !== null) {
                [$z, , $lesbar] = $import->archive($datei, basename($datei), null, null, function (string $ergebnis, string $text, string $nzb) use ($eigener, $pfad, $datei) {
                    $this->zeile($ergebnis, $text, $nzb);
                    if ($eigener === null && $nzb !== $datei && in_array($ergebnis, [NzbImport::FEHLER, NzbImport::GESPERRT], true)) {
                        $this->wegraeumen($nzb, $pfad, $ergebnis); // nur die betroffene NZB aufheben, nicht das ganze Archiv
                    }
                });
                foreach ($z as $k => $n) {
                    $zahl[$k] += $n;
                }
                if ($eigener === null) {
                    $this->wegraeumen($datei, $pfad, $lesbar ? NzbImport::NEU : NzbImport::FEHLER);
                }
                continue;
            }
            [$ergebnis, $text] = $import->file($datei);
            $zahl[$ergebnis]++;
            $this->zeile($ergebnis, $text, $datei);
            if ($eigener === null) {
                $this->wegraeumen($datei, $pfad, $ergebnis);
            }
        }
        if ($eigener === null) {
            $this->warteschlange($import, $zahl);
        }
        NzbImport::showNow($zahl[NzbImport::NEU]);
        $this->info(NzbImport::summary($zahl));
        return self::SUCCESS;
    }

    private function zeile(string $ergebnis, string $text, string $datei): void
    {
        $this->line(sprintf('%s: %s%s', $ergebnis, $ergebnis === NzbImport::FEHLER ? basename($datei) . ': ' : '', $text));
    }

    /** Rest großer Uploads von der Webseite. Wird dem Uploader angerechnet, dessen ID der Ordner trägt. */
    private function warteschlange(NzbImport $import, array &$zahl): void
    {
        foreach (glob(NzbImport::queue() . '/*/*/*.*') ?: [] as $datei) {
            $id = (int) basename(dirname($datei, 2));
            $user = $id ? User::find($id) : null;
            // Konto inzwischen gelöscht, gesperrt oder kein Uploader mehr: nicht mehr einlesen
            if (!$id || ($user?->isUploader() && !$user->is_banned)) {
                [$ergebnis, $text] = $import->file($datei, null, $user);
                $zahl[$ergebnis]++;
                $this->zeile($ergebnis, $text, $datei);
            }
            @unlink($datei);
            @rmdir(dirname($datei));
        }
    }

    /** @return list<string> alle NZB-Dateien und Archive unter dem Pfad, ohne die Unterordner "fehler" und "warteschlange" */
    public static function files(string $pfad): array
    {
        if (is_file($pfad)) {
            return [$pfad];
        }
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($pfad, \FilesystemIterator::SKIP_DOTS),
            fn ($f) => !($f->isDir() && in_array($f->getFilename(), ['fehler', 'warteschlange'], true))
        ), \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD);
        foreach ($it as $f) {
            if ($f->isFile() && in_array(strtolower($f->getExtension()), ['nzb', 'zip', 'rar'], true)) {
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
