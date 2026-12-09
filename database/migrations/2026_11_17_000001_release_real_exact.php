<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('releases', function (Blueprint $t) {
            // true: Größe/Anzahl stammen aus der PAR2 (genau). false: geschätzt (Artikel-Bytes, yEnc-Kopf).
            $t->boolean('real_exact')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('releases', fn (Blueprint $t) => $t->dropColumn('real_exact'));
    }
};
