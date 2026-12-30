<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('uploader_since')->nullable();     // gesetzt = Uploader (hat damit VIP)
            $t->timestamp('uploader_warned_at')->nullable(); // Hinweis "bald kein Uploader mehr" verschickt
        });
        Schema::create('uploads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Wird das Release später aufgeräumt, zählt der Upload trotzdem weiter
            $t->foreignId('release_id')->nullable()->constrained()->nullOnDelete();
            $t->string('file');
            $t->string('result', 32);
            $t->string('text', 600)->default('');
            $t->boolean('counts')->default(false); // neues, sofort sichtbares Release: nur das hält den Uploader-Status
            $t->timestamps();
            $t->index(['user_id', 'counts', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uploads');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['uploader_since', 'uploader_warned_at']));
    }
};
