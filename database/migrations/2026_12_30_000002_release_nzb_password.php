<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('releases', function (Blueprint $t) {
            // Archiv-Passwort aus einer eingelesenen NZB. Ohne es ist das Release wertlos, darum steht es auch in der ausgelieferten NZB.
            $t->string('nzb_password')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('releases', fn (Blueprint $t) => $t->dropColumn('nzb_password'));
    }
};
