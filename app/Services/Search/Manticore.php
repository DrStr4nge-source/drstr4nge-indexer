<?php
namespace App\Services\Search;

/**
 * Schlanker Manticore-Client über das MySQL-Protokoll (Port 9306), ohne Zusatzpaket.
 * Die Verbindung ist austauschbar (für Tests); im Betrieb wird sie per PDO aufgebaut.
 */
class Manticore
{
    /** Sonderzeichen der Manticore-Abfragesprache, die maskiert werden müssen. */
    private const SPECIAL = ['\\', '!', '"', '$', "'", '(', ')', '-', '/', '<', '@', '^', '|', '~', '&', '=', '*', '?', '%'];

    /** @var \PDO|object|null */
    private $pdo;

    /** true = Verbindung wurde von außen gesetzt (Tests); dann nie selbst neu verbinden. */
    private bool $fixedConnection = false;

    /** @var callable|null Baut eine Verbindung; nur in Tests gesetzt. */
    private $factory = null;

    public function __construct(
        private string $table = 'releases_idx',
        private int $maxResults = 10000,
        $pdo = null,
        private array $dsn = [],
    ) {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $this->table)) {
            throw new \InvalidArgumentException('Ungültiger Tabellenname für Manticore.');
        }
        if (is_callable($pdo)) {
            // Fabrik: wird bei jedem Verbindungsaufbau erneut gerufen (für Tests des Neuverbindens)
            $this->factory = $pdo;
            $this->pdo = null;
        } else {
            $this->pdo = $pdo;
            // Feste Verbindung von außen (bestehende Tests): die darf nie verworfen werden,
            // sie liesse sich nicht wieder aufbauen.
            $this->fixedConnection = $pdo !== null;
        }
    }

    public static function fromConfig(): self
    {
        $c = config('indexer.manticore');
        return new self((string) $c['table'], (int) $c['max_results'], null, ['host' => $c['host'], 'port' => (int) $c['port']]);
    }

    /** Einzelnes Wort maskieren (ein Backslash; PDO verdoppelt ihn beim Quoten, wie Manticore es verlangt). */
    public static function escape(string $term): string
    {
        $out = '';
        foreach (mb_str_split($term) as $ch) {
            $out .= in_array($ch, self::SPECIAL, true) ? '\\' . $ch : $ch;
        }
        return $out;
    }

    /**
     * Macht aus einer Nutzereingabe eine sichere Manticore-Abfrage: alle Wörter müssen vorkommen,
     * Wörter ab 2 Zeichen auch als Wortanfang (Matr findet Matrix).
     */
    public static function matchExpression(?string $q): ?string
    {
        // Wie Manticore standardmäßig indexiert: nur Buchstaben und Ziffern bilden Wörter, alles andere trennt
        $q = (string) $q;
        if (!mb_check_encoding($q, 'UTF-8')) {
            $q = mb_convert_encoding($q, 'UTF-8', 'UTF-8');   // ungültige Bytes verwerfen
        }
        // ?: [] weil preg_split mit /u bei kaputten Bytes false liefert - das gab einen TypeError
        $words = preg_split('/[^\p{L}\p{N}]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $parts = [];
        foreach (array_slice($words, 0, 16) as $w) {
            $w = self::escape(mb_substr($w, 0, 64)); // Sicherheitsnetz, sollte hier nichts mehr finden
            $parts[] = mb_strlen($w) >= 2 ? $w . '*' : $w;
        }
        return $parts ? implode(' ', $parts) : null;
    }

    public function createTable(): void
    {
        $this->exec("CREATE TABLE IF NOT EXISTS {$this->table}(name text, category_id int, posted_at timestamp, size bigint) min_prefix_len='2'");
    }

    public function truncate(): void
    {
        $this->exec("TRUNCATE TABLE {$this->table}");
    }

    /** @param array<int,array{id:int,name:string,category_id:int,posted_at:int,size:int}> $rows */
    public function upsert(array $rows): void
    {
        if (!$rows) {
            return;
        }
        $values = [];
        $params = [];
        foreach ($rows as $r) {
            $values[] = sprintf('(%d, ?, %d, %d, %d)', $r['id'], $r['category_id'], max(0, $r['posted_at']), max(0, $r['size']));
            $params[] = $r['name'];
        }
        $this->run("REPLACE INTO {$this->table}(id, name, category_id, posted_at, size) VALUES " . implode(', ', $values), $params);
    }

    /** @param int[] $ids */
    public function delete(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        foreach (array_chunk($ids, 1000) as $chunk) {
            $this->exec("DELETE FROM {$this->table} WHERE id IN (" . implode(',', $chunk) . ')');
        }
    }

    /**
     * @param int[] $categories
     * @return array{ids:int[],total:int}|null null = Abfrage leer (dann normale Suche nutzen)
     */
    public function search(?string $q, array $categories = [], ?int $postedAfter = null, int $offset = 0, int $limit = 50): ?array
    {
        $match = self::matchExpression($q);
        if ($match === null) {
            return null;
        }
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        if ($offset >= $this->maxResults) {
            return ['ids' => [], 'total' => $this->maxResults];
        }
        $limit = min($limit, $this->maxResults - $offset);

        $sql = "SELECT id FROM {$this->table} WHERE MATCH(?)";
        if ($categories) {
            $sql .= ' AND category_id IN (' . implode(',', array_map('intval', $categories)) . ')';
        }
        if ($postedAfter !== null) {
            $sql .= ' AND posted_at >= ' . max(0, $postedAfter);
        }
        $maxMatches = max(1000, $offset + $limit);
        $sql .= " ORDER BY posted_at DESC, id DESC LIMIT $offset, $limit OPTION max_matches=$maxMatches";

        $rows = $this->run($sql, [$match]);
        $ids = array_map(fn ($r) => (int) $r['id'], $rows);

        $total = count($ids) + $offset;
        foreach ($this->run('SHOW META') as $m) {
            if (($m['Variable_name'] ?? null) === 'total_found') {
                // 0 bedeutet: SHOW META lief auf einer neuen Verbindung (die alte war weggebrochen)
                // und weiss nichts von der Abfrage. Dann die Ersatzzahl behalten - sonst zeigte
                // die Seite Zeilen und daneben "0 Treffer".
                if ((int) $m['Value'] > 0) {
                    $total = (int) $m['Value'];
                }
            }
        }
        return ['ids' => $ids, 'total' => min($total, $this->maxResults)];
    }

    private function connection()
    {
        if ($this->pdo === null && $this->factory !== null) {
            $this->pdo = ($this->factory)();
            return $this->pdo;
        }
        if ($this->pdo === null) {
            $this->pdo = new \PDO(
                sprintf('mysql:host=%s;port=%d', $this->dsn['host'] ?? '127.0.0.1', $this->dsn['port'] ?? 9306),
                null,
                null,
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_EMULATE_PREPARES => true, // Manticore: Werte clientseitig einsetzen
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                    \PDO::ATTR_TIMEOUT => 3,
                ]
            );
        }
        return $this->pdo;
    }

    /**
     * Manticore schließt untätige Verbindungen von selbst. Ein lang laufender Prozess (Crawler, Helfer)
     * hält die PDO-Verbindung aber für seine ganze Laufzeit; der nächste Befehl scheitert dann mit
     * "MySQL server has gone away". Ohne das Verwerfen hier bliebe $this->pdo gesetzt und JEDER weitere
     * Befehl dieses Prozesses würde scheitern - der Index liefe dauerhaft hinterher.
     */
    private function isLostConnection(\Throwable $e): bool
    {
        $m = $e->getMessage();
        foreach (['gone away', 'Lost connection', 'Error while sending', 'broken pipe', 'not connected', 'Connection refused', 'Connection reset'] as $needle) {
            if (stripos($m, $needle) !== false) {
                return true;
            }
        }
        return false;
    }

    /** Führt $fn aus; bei abgerissener Verbindung einmal neu verbinden und wiederholen. */
    private function withReconnect(callable $fn)
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            if (!$this->isLostConnection($e) || $this->fixedConnection) {
                throw $e;
            }
            $this->pdo = null;   // tote Verbindung verwerfen, connection() baut eine neue
            return $fn();
        }
    }

    private function exec(string $sql): void
    {
        $this->withReconnect(function () use ($sql): void {
            $this->connection()->exec($sql);
        });
    }

    private function run(string $sql, array $params = []): array
    {
        return $this->withReconnect(function () use ($sql, $params): array {
            $st = $this->connection()->prepare($sql);
            $st->execute($params);
            return $st->columnCount() > 0 ? $st->fetchAll(\PDO::FETCH_ASSOC) : [];
        });
    }
}
