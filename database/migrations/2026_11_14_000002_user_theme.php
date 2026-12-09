<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jeder Nutzer darf sein Design selbst wählen. Leer = das vom Admin vorgegebene. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'theme')) {
            // Ohne after(): die Spalte hängt hinten an, egal wie die Tabelle sonst aussieht
            Schema::table('users', fn (Blueprint $t) => $t->string('theme', 20)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'theme')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('theme'));
        }
    }
};
