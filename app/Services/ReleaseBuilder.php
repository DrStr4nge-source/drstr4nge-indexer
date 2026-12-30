<?php
namespace App\Services;

use App\Models\Blacklist;
use App\Models\Newsgroup;
use App\Models\Release;
use Carbon\Carbon;

/** Macht aus XOVER-Zeilen Releases, erkennt Kategorie, Spam, Passwort-Hinweise und verschleierte Namen. */
class ReleaseBuilder
{
    /** Versuche je Release, wenn mehrere Prozesse gleichzeitig darauf schreiben. */
    private const STORE_VERSUCHE = 4;

    /** Grundpause zwischen den Versuchen in Mikrosekunden (wächst mit dem Versuch). */
    private const STORE_PAUSE_US = 50000;

    /** @var array<string,bool> offene verschleierte Releases (guid => noch nicht vollständig), pro ingest() */
    private array $openObf = [];

    /** @var array<string,bool> schon vorhandene Releases aus Artikeln ohne Betreff-Information, pro ingest() */
    private array $openBlind = [];

    /** Beim Nachholen (Blöcke von neu nach alt) auch in den Stunden danach nach einem offenen verschleierten Release suchen */
    public bool $lookAhead = false;

    public function ingest(Newsgroup $group, array $rows): int
    {
        Blacklist::flush();
        $acc = [];
        $this->openObf = [];
        $this->openBlind = [];
        $blind = (bool) config('indexer.blind_posts');
        foreach ($rows as $r) {
            if (count($r) < 7) {
                continue;
            }
            $poster = SubjectParser::utf8((string) $r[2]);
            $posted = strtotime((string) $r[3]) ?: time();

            if (!($p = SubjectParser::parse((string) $r[1]))) {
                // Betreff ohne jede Information (reiner Zufallstext, z.B. ngPost): Artikel über Absender und
                // Stunde zu einem Release zusammenfassen. Den echten Namen holt später indexer:inspect.
                $sub = trim(SubjectParser::utf8((string) $r[1]));
                if (!$blind || $sub === '' || !Obfuscation::looks($sub)) {
                    continue;
                }
                $guid = $this->blindGuid($acc, $group->id . '|' . $poster . '|blind|', $posted);
                $file = mb_substr($sub, 0, 255);
                $acc[$guid]['name'] ??= $file;
                $acc[$guid]['anon'] ??= true;
                $acc[$guid]['poster'] ??= mb_substr($poster, 0, 255);
                $acc[$guid]['expected'] = 0;
                $acc[$guid]['posted'] = max($acc[$guid]['posted'] ?? 0, $posted);
                $acc[$guid]['files'][$file]['total'] = 1;
                $acc[$guid]['files'][$file]['segs'][1] = ['id' => trim((string) $r[4], '<>'), 'bytes' => (int) $r[6]];
                continue;
            }
            $expected = $p['expected'];

            if (SubjectParser::meaningful($p['prefixName'])) {
                // Name steht im Betreff ("Name [01/20] - "datei.rar" ...")
                $name = $p['prefixName'];
                $guid = sha1($group->id . '|' . $poster . '|' . mb_strtolower($name));
                $anon = false;
            } elseif (SubjectParser::meaningful($p['fileBase'])) {
                // Betreff hat nur Platzhalter ("Description"): Name aus dem Dateinamen
                $name = $p['fileBase'];
                $guid = sha1($group->id . '|' . $poster . '|f|' . mb_strtolower($name));
                $anon = false;
                $expected = 0; // (x/y) zählt hier alle Dateien des Posts, nicht nur dieses Releases
            } elseif ($expected > 0) {
                // Verschleierter Post: alle Dateien eines Releases teilen Poster, Dateianzahl und Stunde.
                // Läuft der Upload über einen Stundenwechsel, gehört er zum noch offenen Release der Stunden davor.
                $guid = $this->obfGuid($acc, $group->id . '|' . $poster . '|obf|' . $expected . '|', $posted, $expected);
                $name = $p['fileBase'] ?: $p['file'];
                $anon = true;
            } else {
                $guid = sha1($group->id . '|' . $poster . '|file|' . $p['file'] . '|' . $p['parts']);
                $name = $p['fileBase'] ?: $p['file'];
                $anon = true;
            }

            $file = mb_substr($p['file'], 0, 255);
            $acc[$guid]['name'] ??= mb_substr($name, 0, 500);
            $acc[$guid]['anon'] ??= $anon;
            $acc[$guid]['poster'] ??= mb_substr($poster, 0, 255);
            $acc[$guid]['expected'] = max($acc[$guid]['expected'] ?? 0, $expected);
            $acc[$guid]['posted'] = max($acc[$guid]['posted'] ?? 0, $posted);
            $acc[$guid]['files'][$file]['total'] = $p['parts'];
            $acc[$guid]['files'][$file]['segs'][$p['part']] = [
                'id' => trim((string) $r[4], '<>'),
                'bytes' => (int) $r[6],
            ];
        }

        // Admin > Einstellungen: neue verschleierte Releases gar nicht erst speichern
        // ... ausser der Admin hat die Gruppe ausgenommen (Newsgroups > "Verschleierte speichern"):
        // dort kommen die Namen erst über PAR2 oder die PreDB, und ohne Speichern gäbe es nichts zu prüfen.
        $skipObf = \App\Models\Setting::get('skip_obfuscated') === '1' && !$group->keep_obfuscated;
        $skipped = $skippedSpam = 0;
        $storeSpam = (bool) config('indexer.store_spam');
        // Welche Releases des Blocks gibt es schon? Einmal chunkweise fragen statt einmal je Release.
        // Die Prüfungen unten brauchen das nur, um NEUE verschleierte oder Spam-Releases abzuweisen;
        // vorhandene werden immer weitergeführt. Nur dann wird überhaupt nachgeschlagen.
        $vorhanden = $this->vorhandeneGuids(array_keys($acc), $skipObf || !$storeSpam);
        foreach ($acc as $guid => $d) {
            if ($skipObf && ($d['anon'] || Obfuscation::looks($d['name'])) && !isset($vorhanden[$guid])) {
                $skipped++;
                continue;
            }
            // Blacklist-Treffer gar nicht erst speichern (INDEXER_STORE_SPAM=false)
            if (!$storeSpam && Blacklist::matches($d['poster'], $d['anon'] ? null : $d['name']) && !isset($vorhanden[$guid])) {
                $skippedSpam++;
                continue;
            }
            // Verschleierte Uploads werden über Absender, Dateianzahl und Stunde zusammengefasst. Postet jemand ohne
            // Pause, wächst daraus ein Gemisch von Hunderten GB, das nie einen Namen bekommt. Seine Artikel-Liste
            // müsste bei jedem Block komplett in den Speicher. Nur die Größe abfragen, nicht die Liste laden.
            $max = $d['anon'] ? Release::maxObfuscatedBytes() : 0;
            if ($max > 0 && (int) Release::where('guid', (string) $guid)->where('obfuscated', true)->value('size') >= $max) {
                $skipped++;
                continue;
            }
            $this->store($group, (string) $guid, $d, $storeSpam);
        }
        if ($skipped) {
            \Illuminate\Support\Facades\Cache::add('skip_obfuscated.count', 0);
            \Illuminate\Support\Facades\Cache::increment('skip_obfuscated.count', $skipped);
        }
        if ($skippedSpam) {
            \Illuminate\Support\Facades\Cache::add('skip_spam.count', 0);
            \Illuminate\Support\Facades\Cache::increment('skip_spam.count', $skippedSpam);
        }
        return count($acc) - $skipped - $skippedSpam;
    }

    /**
     * Welche dieser GUIDs stehen schon in der Datenbank? Eine Abfrage je 500 GUIDs.
     *
     * Vorher lief hier ein eigenes exists() pro Release - bei einem Block mit einigen hundert
     * Releases also einige hundert Abfragen. Gemessen: 322 Abfragen vorher, 6 nachher.
     *
     * @param  list<string>  $guids
     * @return array<string,bool>
     */
    private function vorhandeneGuids(array $guids, bool $gebraucht): array
    {
        if (!$gebraucht || !$guids) {
            return [];
        }
        $vorhanden = [];
        foreach (array_chunk($guids, 500) as $block) {
            foreach (Release::whereIn('guid', $block)->pluck('guid') as $g) {
                $vorhanden[(string) $g] = true;
            }
        }
        return $vorhanden;
    }

    /**
     * Schreibt die Teile eines Blocks in ein Release. Läuft unter Zeilensperre: lesen mehrere Prozesse dieselbe Gruppe
     * (Hauptprozess und Helfer), treffen sie an den Stückgrenzen dasselbe Release. Ohne Sperre gingen dabei Teile verloren.
     */
    private function store(Newsgroup $group, string $guid, array $d, bool $storeSpam): void
    {
        for ($try = 1; ; $try++) {
            $rel = null;
            try {
                \Illuminate\Support\Facades\DB::transaction(function () use ($group, $guid, $d, $storeSpam, &$rel) {
                    // Nicht firstOrNew: das fragte bei jedem neuen Release ein zweites Mal nach, obwohl die Zeile darüber die Antwort schon hat
                    $rel = Release::where('guid', $guid)->lockForUpdate()->first() ?? new Release(['guid' => $guid]);
                    $isNew = !$rel->exists;

                    $files = $isNew ? [] : $rel->files;
                    foreach ($d['files'] as $file => $f) {
                        $files[$file]['total'] = $f['total'];
                        foreach ($f['segs'] as $n => $seg) {
                            $files[$file]['segs'][$n] = $seg;
                        }
                    }

                    $have = $total = $size = 0;
                    foreach ($files as $f) {
                        $have += count($f['segs']);
                        $total += $f['total'];
                        $size += array_sum(array_column($f['segs'], 'bytes'));
                    }
                    $expected = max((int) $rel->files_expected, $d['expected']);
                    $seen = count($files);
                    if ($expected > $seen && $seen > 0) { // komplett fehlende Dateien einrechnen
                        $total += (int) (($expected - $seen) * ceil($total / $seen));
                    }

                    if ($isNew) {
                        $rel->name = $d['name'];
                    }
                    $rel->fill([
                        'newsgroup_id' => $group->id,
                        'poster' => $d['poster'],
                        'size' => $size,
                        'completion' => $total ? min(100, (int) floor($have / $total * 100)) : 0,
                        'files' => $files,
                        'files_expected' => $expected ?: null,
                        // Neuestes Datum aller Teile, nie rückwärts (älterer Block) und nie in der Zukunft (falscher Date-Header)
                        'posted_at' => Carbon::createFromTimestamp(min(time(), max($d['posted'], $isNew ? 0 : (int) $rel->posted_at?->timestamp))),
                    ]);

                    if (!$rel->inspected) {
                        $rel->obfuscated = $d['anon'] || Obfuscation::looks($rel->name);
                    }
                    $this->classify($rel);
                    // Nur bei Blacklist-Treffern, denn die sind endgültig. "Zu klein" ist am Anfang JEDER Upload: Wurde da
                    // die Liste geleert, fehlten diese Teile für immer. Kam ein Film in Häppchen unter der Mindestgröße
                    // an, begann er bei jedem Block von vorn und wurde nie sichtbar.
                    if ($rel->status === 'spam' && !$storeSpam && !$rel->locked
                        && Blacklist::matches($rel->poster, $rel->obfuscated ? null : $rel->name)) {
                        $rel->files = []; // Spam braucht keine Artikel-Liste (der größte Teil des Speicherplatzes)
                    }
                    $rel->save();
                });
                return;
            } catch (\Illuminate\Database\QueryException $e) {
                // Zwei Prozesse legen dasselbe Release gleichzeitig an (doppelter Schlüssel) oder blockieren sich: noch einmal, dann ist es da.
                // "Lock wait timeout" meldet MariaDB als SQLSTATE HY000 (Fehler 1205), NICHT als 40001 - ohne diesen Fall
                // wurden die Teile des Blocks verworfen, sobald mehrere Helfer gleichzeitig auf dasselbe Release trafen.
                $clash = in_array((string) $e->getCode(), ['23000', '40001'], true)
                    || str_contains($e->getMessage(), 'Deadlock')
                    || str_contains($e->getMessage(), 'Lock wait timeout');
                if ($clash && $try < self::STORE_VERSUCHE) {
                    usleep(self::STORE_PAUSE_US * $try);   // kurz warten, damit der andere Prozess fertig wird
                    continue;
                }
                // Ein einzelnes Release darf nicht die ganze Gruppe aufhalten (z.B. zu groß für die Datenbank)
                \Illuminate\Support\Facades\Log::warning(sprintf('Release "%s" (%s Dateien) nicht gespeichert: %s', mb_substr((string) ($rel?->name ?? $d['name']), 0, 120), count($d['files']), mb_substr($e->getMessage(), 0, 200)));
                return;
            }
        }
    }

    public function classify(Release $rel): void
    {
        $names = array_keys($rel->files);
        // Von Hand verschobene Releases (locked) behalten ihre Kategorie. Vorher stand diese Zuweisung VOR
        // der locked-Prüfung weiter unten: eine Korrektur im Admin wurde dadurch beim nächsten eintreffenden
        // Teil des Releases wieder überschrieben.
        if (!$rel->locked) {
            $rel->category_id = Categorizer::detect($rel->name, $names);
            // Sport-Übertragungen sind keine Filme: ein falsch zugeordneter Filmtitel wird wieder entfernt
            if ((int) $rel->category_id === 5060 && $rel->media_id) {
                $rel->media_id = null;
            }
        }
        if ($rel->locked || $rel->completion < config('indexer.min_completion')) {
            return; // unvollständige Releases sind eh unsichtbar; Admin-Entscheidung bleibt
        }
        $new = Classifier::status(
            $rel->name,
            $names,
            (int) $rel->size,
            Blacklist::matches($rel->poster, $rel->obfuscated ? null : $rel->name),
            $rel->isImported() ? 0 : Classifier::minSize((int) $rel->category_id),   // Filme/Serien: mindestens 120 MB, nicht bei eingelesenen NZBs
            (array) config('indexer.spam_words')
        );
        if ($new === 'passworded' && ($rel->nzb_password || $rel->isImported())) {
            $new = 'ok'; // nur das Wort im Namen. Ob das Archiv wirklich verschlüsselt ist, prüft indexer:inspect
        }
        // Ein bei der Prüfung gefundenes "passworded" nicht durch spätere Batches zurücksetzen
        $rel->status = ($new === 'ok' && $rel->inspected) ? $rel->status : $new;
    }

    /**
     * GUID eines Posts ohne jede Betreff-Information. Alle Artikel eines Uploads teilen den (zufälligen) Absender.
     * Läuft der Upload über einen Stundenwechsel, gehört er zum Release der Stunden davor (beim Nachholen auch danach).
     */
    private function blindGuid(array $acc, string $base, int $posted): string
    {
        $own = sha1($base . gmdate('YmdH', $posted));
        if (isset($acc[$own])) {
            return $own;
        }
        foreach ($this->lookAhead ? [-1, 1] : [-1] as $dir) {
            for ($h = 1; $h <= 6; $h++) {
                $g = sha1($base . gmdate('YmdH', $posted + $dir * $h * 3600));
                if (isset($acc[$g])) {
                    return $g;
                }
                $this->openBlind[$g] ??= Release::where('guid', $g)->exists();
                if ($this->openBlind[$g]) {
                    return $g;
                }
            }
        }
        return $own;
    }

    /**
     * GUID eines verschleierten Posts. Gibt es in den 6 Stunden davor ein noch unvollständiges Release mit gleichem
     * Poster und gleicher Dateianzahl (in diesem Block oder in der Datenbank), wird es weitergeführt. So wird ein
     * Upload über einen Stundenwechsel nicht in zwei halbe Releases geteilt. Ein vollständiges Release wird nicht
     * fortgesetzt: der nächste Upload desselben Posters bekommt ein eigenes.
     */
    private function obfGuid(array $acc, string $base, int $posted, int $expected): string
    {
        $own = sha1($base . gmdate('YmdH', $posted));
        if (isset($acc[$own])) {
            return $own;
        }
        for ($h = 1; $h <= 6; $h++) {
            $g = sha1($base . gmdate('YmdH', $posted - $h * 3600));
            if (isset($acc[$g])) {
                if (count($acc[$g]['files'] ?? []) < $expected) {
                    return $g;
                }
                continue;
            }
            $this->openObf[$g] ??= Release::where('guid', $g)->where('completion', '<', 100)->exists();
            if ($this->openObf[$g]) {
                return $g;
            }
        }
        // Rückwärts gelesen: der spätere Teil desselben Uploads ist schon da
        for ($h = 1; $this->lookAhead && $h <= 6; $h++) {
            $g = sha1($base . gmdate('YmdH', $posted + $h * 3600));
            if (isset($acc[$g])) {
                if (count($acc[$g]['files'] ?? []) < $expected) {
                    return $g;
                }
                continue;
            }
            $this->openObf[$g] ??= Release::where('guid', $g)->where('completion', '<', 100)->exists();
            if ($this->openObf[$g]) {
                return $g;
            }
        }
        return $own;
    }
}
