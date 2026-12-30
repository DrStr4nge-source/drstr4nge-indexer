<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('newsgroups', function (Blueprint $t) {
            // Aus dem Crawler genommen, Releases bleiben. Die Zeile muss bleiben: Der Gruppenname steht in jeder NZB,
            // und am Fremdschlüssel hängt "Gruppe weg = Releases weg".
            $t->boolean('removed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('newsgroups', fn (Blueprint $t) => $t->dropColumn('removed'));
    }
};
