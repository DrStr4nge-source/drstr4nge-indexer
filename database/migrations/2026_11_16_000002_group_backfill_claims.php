<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('newsgroups', function (Blueprint $t) {
            $t->text('backfill_claims')->nullable(); // Stücke des Rückstands, die gerade ein Prozess liest: Prozessnummer => [von, bis]
        });
    }

    public function down(): void
    {
        Schema::table('newsgroups', fn (Blueprint $t) => $t->dropColumn('backfill_claims'));
    }
};
