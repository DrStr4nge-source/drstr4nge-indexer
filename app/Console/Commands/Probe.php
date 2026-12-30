<?php
namespace App\Console\Commands;

use App\Models\Newsgroup;
use App\Models\Release;
use App\Services\Nntp;
use App\Services\Obfuscation;
use App\Services\SubjectParser;
use Illuminate\Console\Command;

/** Liest eine Stichprobe einer Gruppe und zeigt, was der Indexer mit den Artikeln machen würde. Ändert nichts. */
class Probe extends Command
{
    protected $signature = 'indexer:probe {group : Name der Newsgroup} {--spanne=2000000 : so viele der neuesten Artikel abdecken} {--stellen=10 : Stichproben} {--je=2000 : Artikel je Stichprobe}';
    protected $description = 'Zeigt an einer Stichprobe, warum Releases einer Gruppe fehlen (nur lesen)';

    /** Welchen Weg nimmt dieser Betreff in ReleaseBuilder::ingest()? */
    public static function weg(string $subject): string
    {
        $p = SubjectParser::parse($subject);
        if (!$p) {
            return Obfuscation::looks(trim(SubjectParser::utf8($subject))) ? 'zufall' : 'verworfen';
        }
        if (SubjectParser::meaningful($p['prefixName']) || SubjectParser::meaningful($p['fileBase'])) {
            return 'name';
        }
        return $p['expected'] > 0 ? 'gruppiert' : 'einzeln';
    }

    public function handle(Nntp $nntp): int
    {
        $g = Newsgroup::where('name', $this->argument('group'))->first();
        if (!$g) {
            $this->error('Diese Gruppe gibt es im Indexer nicht.');
            return self::FAILURE;
        }
        $texte = [
            'name' => 'Name im Betreff lesbar',
            'gruppiert' => 'verschleiert, mit Dateizähler (zusammenfassbar)',
            'einzeln' => 'verschleiert, ohne Dateizähler (jede Datei ein eigener Eintrag)',
            'zufall' => 'nur Zufallstext (über den Absender zusammengefasst)',
            'verworfen' => 'nicht lesbar, wird verworfen',
        ];
        $nntp->connect();
        [$low, $high] = $nntp->group($g->name);
        $stellen = max(1, (int) $this->option('stellen'));
        $je = max(1, (int) $this->option('je'));
        $von = max($low, $high - max($je, (int) $this->option('spanne')));
        $zahl = $poster = $bytes = $bsp = [];
        $n = 0;
        $alt = $neu = null;
        for ($i = 0; $i < $stellen; $i++) {
            $a = $von + intdiv(($high - $von) * $i, $stellen);
            foreach ($nntp->xover($a, min($high, $a + $je - 1)) as $r) {
                if (count($r) < 7) {
                    continue;
                }
                $n++;
                $w = self::weg((string) $r[1]);
                $zahl[$w] = ($zahl[$w] ?? 0) + 1;
                $bytes[$w] = ($bytes[$w] ?? 0) + (int) $r[6];
                $poster[$w][(string) $r[2]] = true;
                if ($t = strtotime((string) $r[3])) {
                    $alt = min($alt ?? $t, $t);
                    $neu = max($neu ?? $t, $t);
                }
                if (count($bsp[$w] ?? []) < 4 && !in_array($r[1], array_column($bsp[$w] ?? [], 0), true)) {
                    $bsp[$w][] = [$r[1], $r[2]];
                }
            }
        }
        $nntp->close();

        $f = fn ($x) => number_format((int) $x, 0, ',', '.');
        $this->info("{$g->name}: {$f($n)} Artikel gelesen, zwischen {$f($von)} und {$f($high)}"
            . ($alt ? ', vom ' . gmdate('d.m. H:i', $alt) . ' bis ' . gmdate('d.m. H:i', $neu) . ' UTC' : ''));
        $this->line('Verschleierte speichern: ' . ($g->keep_obfuscated ? 'an' : 'aus') . ', gelesen bis ' . $f($g->last_article) . ', offen ' . $f($g->backfillOpen()));
        foreach ($texte as $w => $text) {
            if (empty($zahl[$w])) {
                continue;
            }
            $this->newLine();
            $this->line(sprintf('<options=bold>%.1f %%</> %s - %s Absender, im Schnitt %s KB', $zahl[$w] / $n * 100, $text, $f(count($poster[$w])), $f($bytes[$w] / $zahl[$w] / 1024)));
            foreach ($bsp[$w] as [$s, $p]) {
                $this->line('   ' . mb_substr(SubjectParser::utf8((string) $s), 0, 170) . '   <' . mb_substr(SubjectParser::utf8((string) $p), 0, 50) . '>');
            }
        }
        $this->newLine();
        $this->line('<options=bold>In der Datenbank, letzte 3 Tage angelegt</>');
        $rows = Release::where('newsgroup_id', $g->id)->where('created_at', '>=', now()->subDays(3))
            ->groupBy('status', 'obfuscated', 'inspected')
            ->selectRaw('status, obfuscated, inspected, count(*) n, sum(case when size >= 52428800 then 1 else 0 end) gross, sum(case when completion >= 90 then 1 else 0 end) voll')->toBase()->get();
        foreach ($rows as $r) {
            $this->line(sprintf('   %s, %s, %s: %s (ab 50 MB: %s, vollständig: %s)', $r->status, $r->obfuscated ? 'verschleiert' : 'mit Namen',
                $r->inspected ? 'geprüft' : 'ungeprüft', $f($r->n), $f($r->gross), $f($r->voll)));
        }
        if ($rows->isEmpty()) {
            $this->line('   nichts');
        }
        return self::SUCCESS;
    }
}
