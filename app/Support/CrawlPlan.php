<?php
namespace App\Support;

/** Teilt die Verbindungen zum Usenet-Server auf die beiden Bahnen des Crawlers auf. Reine Rechnung, ohne Datenbank. */
class CrawlPlan
{
    /**
     * @return array{heads:int, backlog:int} heads = Verbindungen, die fürs Neueste frei bleiben;
     *                                       backlog = Prozesse, die gleichzeitig Rückstand lesen dürfen
     *
     * Fürs Neueste bleibt ein Viertel der Verbindungen frei (mindestens eine, höchstens eine je Gruppe).
     * Der Rest liest Rückstand - aber nie mehr Prozesse als Gruppen plus INDEXER_CRAWL_HELPERS, damit
     * die Datenbank bei sehr vielen Verbindungen nicht von Schreibern überrannt wird.
     */
    public static function lanes(int $connections, int $groups, int $helpers): array
    {
        $connections = max(1, $connections);
        $groups = max(1, $groups);
        $heads = max(1, min($groups, intdiv($connections, 4)));
        $backlog = max(0, min($connections - $heads, $groups + max(0, $helpers)));
        return ['heads' => $heads, 'backlog' => $backlog];
    }
}
