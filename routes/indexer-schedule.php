<?php
// DrStr4nge Indexer: Zeitplan. Wird aus routes/console.php eingebunden und kommt mit jedem Update mit.
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Jede Minute: läuft schon ein Crawl, passiert nichts. So folgt Lauf auf Lauf ohne Leerlauf.
Schedule::command('indexer:crawl')->everyMinute()->withoutOverlapping(120)
    ->after(fn () => Cache::forever('schedule.last.crawl', time()));
Schedule::command('indexer:inspect')->everyFiveMinutes()->withoutOverlapping(120)
    ->after(fn () => Cache::forever('schedule.last.inspect', time()));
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
Schedule::command('indexer:backup')->dailyAt(config('indexer.backup.time', '03:30'))->timezone(config('indexer.timezone'))->withoutOverlapping(180)
    ->after(fn () => Cache::forever('schedule.last.backup', time()));
Schedule::command('indexer:health')->everyFifteenMinutes()->withoutOverlapping(30)
    ->after(fn () => Cache::forever('schedule.last.health', time()));
if (config('indexer.manticore.enabled')) {
    Schedule::command('indexer:search-index')->weeklyOn(1, '05:00')->timezone(config('indexer.timezone'))
    ->after(fn () => Cache::forever('schedule.last.search-index', time()));
}

