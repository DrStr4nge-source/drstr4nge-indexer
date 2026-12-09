<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Das Forum wurde aus dem Indexer entfernt. Diese Migration räumt die Reste auf:
 * alle Tabellen mit der Vorsilbe forum_ und die Einstellungen dazu.
 * Bei einer neuen Installation gibt es nichts zu tun.
 */
return new class extends Migration {
    /** Reihenfolge: zuerst die Tabellen mit Verweisen, dann die Haupttabellen. */
    private const TABLES = [
        'thread_releases', 'release_sources', 'posts', 'threads', 'sections',
        'pm_messages', 'pm_participants', 'pm_threads', 'ticket_messages', 'tickets',
        'reports', 'shouts', 'audit_logs', 'external_indexers', 'users', 'settings',
    ];

    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (self::TABLES as $t) {
            Schema::dropIfExists('forum_' . $t);
        }
        Schema::enableForeignKeyConstraints();

        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'forum_enabled')->orWhere('key', 'like', 'forum.%')->delete();
        }
    }

    public function down(): void
    {
        // Das Forum gibt es nicht mehr, die Tabellen werden nicht wiederhergestellt.
    }
};
