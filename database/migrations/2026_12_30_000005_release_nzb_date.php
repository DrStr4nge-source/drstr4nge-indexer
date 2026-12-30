<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('releases', function (Blueprint $t) {
            // Nur bei eingelesenen NZBs: echtes Datum im Usenet. posted_at ist bei ihnen der Zeitpunkt des Hochladens,
            // damit sie sofort oben stehen (Startseite, Suche, RSS, Radarr sortieren alle nach posted_at).
            $t->timestamp('nzb_date')->nullable();
        });
        // Schon hochgeladene nach oben holen. Über das Modell speichern, damit auch der Suchindex stimmt.
        $ids = DB::table('uploads')->where('counts', true)->whereNotNull('release_id')->pluck('release_id')
            ->merge(DB::table('releases')->whereNotNull('nzb_password')->pluck('id'))->unique();
        foreach ($ids as $id) {
            if ($r = \App\Models\Release::lite()->find($id)) {
                $r->forceFill(['nzb_date' => $r->posted_at, 'posted_at' => $r->created_at])->save();
            }
        }
    }

    public function down(): void
    {
        Schema::table('releases', fn (Blueprint $t) => $t->dropColumn('nzb_date'));
    }
};
