<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Yayınlanınca haber ver" kaydı. E-posta şifreli saklanır; bildirim
        // gönderildikten sonra kayıt silinir.
        Schema::create('release_subscribers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->text('email');
            $table->char('email_hash', 64);
            $table->timestamp('consented_at');
            $table->timestamps();
            $table->unique(['release_id', 'email_hash']);
        });

        Schema::table('releases', function (Blueprint $table) {
            $table->timestamp('pitch_reminded_at')->nullable()->after('spotify_checked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_subscribers');

        Schema::table('releases', function (Blueprint $table) {
            $table->dropColumn('pitch_reminded_at');
        });
    }
};
