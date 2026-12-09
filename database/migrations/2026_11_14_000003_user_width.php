<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jeder Nutzer darf die Breite des Inhalts selbst wählen. Leer = wie vom Admin vorgegeben. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'layout_width')) {
            Schema::table('users', fn (Blueprint $t) => $t->string('layout_width', 10)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'layout_width')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('layout_width'));
        }
    }
};
