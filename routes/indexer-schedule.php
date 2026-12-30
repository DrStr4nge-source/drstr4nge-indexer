<?php
// DrStr4nge Indexer: Zeitplan. Wird aus routes/console.php eingebunden und kommt mit jedem Update mit.
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

// Jede Minute: läuft schon ein Crawl, passiert nichts. So folgt Lauf auf Lauf ohne Leerlauf.
Schedule::command('indexer:crawl')->everyMinute()->withoutOverlapping(120)
    ->after(fn () => Cache::forever('schedule.last.crawl', time()));
Schedule::command('indexer:inspect')->everyFiveMinutes()->withoutOverlapping(120)
    ->after(fn () => Cache::forever('schedule.last.inspect', time()));
Schedule::command('indexer:import-nzb')->everyFiveMinutes()->withoutOverlapping(60)
    ->after(fn () => Cache::forever('schedule.last.import-nzb', time()));
Schedule::command('indexer:metadata')->everyThirtyMinutes()->withoutOverlapping(120)
    ->after(fn () => Cache::forever('schedule.last.metadata', time()));
Schedule::command('indexer:tvmaze')->hourly()->withoutOverlapping(120)
    ->after(fn () => Cache::forever('schedule.last.tvmaze', time()));
Schedule::command('indexer:pre-fetch')->everyFiveMinutes()->withoutOverlapping(30)
    ->after(fn () => Cache::forever('schedule.last.pre-fetch', time()));
Schedule::command('indexer:pre-deobfuscate')->everyThirtyMinutes()->withoutOverlapping(60)
    ->after(fn () => Cache::forever('schedule.last.pre-deobfuscate', time()));
Schedule::command('indexer:recategorize --if-changed')->everyTenMinutes()->withoutOverlapping(120)
    ->after(fn () => Cache::forever('schedule.last.recategorize', time()));
Schedule::command('indexer:cleanup --nur-klein')->hourly()->withoutOverlapping(55);
Schedule::command('indexer:cleanup')->dailyAt('04:00')->timezone(config('indexer.timezone'))
    ->withoutOverlapping(2880) // nie zwei Aufräum-Läufe gleichzeitig (Sperre höchstens 2 Tage)
    ->after(fn () => Cache::forever('schedule.last.cleanup', time()));
if (config('indexer.optimize.enabled')) {
    // Nach dem Aufräumen: freien Platz zurückgeben, höchstens alle INDEXER_OPTIMIZE_DAYS Tage und nur wenn es sich lohnt
    Schedule::command('indexer:optimize --if-due')->dailyAt('05:00')->timezone(config('indexer.timezone'))
        ->withoutOverlapping(1440)->runInBackground()
        ->after(fn () => Cache::forever('schedule.last.optimize', time()));
}
Schedule::command('indexer:uploaders')->dailyAt('08:10')->timezone(config('indexer.timezone'))->withoutOverlapping(60);
Schedule::command('indexer:backup')->dailyAt(config('indexer.backup.time', '03:30'))->timezone(config('indexer.timezone'))->withoutOverlapping(180)
    ->after(fn () => Cache::forever('schedule.last.backup', time()));
Schedule::command('indexer:health')->everyFifteenMinutes()->withoutOverlapping(30)
    ->after(fn () => Cache::forever('schedule.last.health', time()));
if (config('indexer.manticore.enabled')) {
    Schedule::command('indexer:search-index')->weeklyOn(1, '05:00')->timezone(config('indexer.timezone'))
    ->after(fn () => Cache::forever('schedule.last.search-index', time()));
}


// Nach einem Neustart des Servers oder der Datenbank die Sperren des Zeitplans lösen.
// withoutOverlapping() merkt sich "läuft gerade" in der Datenbank. Wird der Server neu gestartet oder ist die
// Datenbank weg, wenn eine Aufgabe endet, bleibt der Eintrag stehen: Der Crawl wartete dann bis zu zwei Stunden,
// das Aufräumen bis zu zwei Tage, und "schedule:run" meldete nur "No scheduled commands are ready to run".
// Aufgaben von vor dem Neustart laufen nicht mehr: Ihre Verbindung zur Datenbank ist abgerissen. Der Crawl ist
// zusätzlich durch CrawlLock geschützt (prüft, ob der Prozess lebt).
try {
    $bootId = trim((string) @file_get_contents('/proc/sys/kernel/random/boot_id'));
    $dbStart = 0;
    if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
        $dbStart = time() - (int) (DB::selectOne("SHOW GLOBAL STATUS LIKE 'Uptime'")->Value ?? time());
    }
    $merk = Cache::get('schedule.start');
    // Der Startzeitpunkt der Datenbank ist gerechnet und schwankt um eine Sekunde
    if (!is_array($merk) || ($merk['boot'] ?? '') !== $bootId || abs(($merk['db'] ?? 0) - $dbStart) > 5) {
        foreach (Schedule::events() as $event) {
            $event->mutex->forget($event);
        }
        Cache::forever('schedule.start', ['boot' => $bootId, 'db' => $dbStart]);
    }
} catch (\Throwable) {
    // Datenbank nicht erreichbar (startet noch): beim nächsten Aufruf wieder versuchen
}
