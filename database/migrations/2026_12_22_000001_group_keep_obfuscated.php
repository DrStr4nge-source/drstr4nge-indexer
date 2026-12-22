<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('newsgroups', function (Blueprint $t) {
            // Ausnahme von "Verschleierte Releases nicht speichern": in dieser Gruppe trotzdem speichern.
            // Nur eine kleine Spalte mit Vorgabe, die Tabelle hat eine Handvoll Zeilen.
            $t->boolean('keep_obfuscated')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('newsgroups', fn (Blueprint $t) => $t->dropColumn('keep_obfuscated'));
    }
};
