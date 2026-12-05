<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_playlists', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 100);
            $table->string('description', 300)->nullable();
            $table->string('spotify_playlist_id', 64)->nullable()->unique();
            $table->foreignId('genre_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('max_tracks')->default(50);
            $table->unsignedSmallInteger('max_per_artist')->default(2);
            $table->boolean('auto_cover')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('track_count')->default(0);
            $table->string('tracks_hash', 64)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->string('cover_key', 64)->nullable();
            $table->timestamp('cover_updated_at')->nullable();
            $table->string('last_error', 300)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('label_playlists');
    }
};
