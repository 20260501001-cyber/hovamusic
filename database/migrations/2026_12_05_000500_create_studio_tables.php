<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audio_jobs', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('track_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 16);
            $table->string('status', 20)->index();
            $table->string('musical_style', 24)->nullable();
            $table->string('loudness', 8)->nullable();
            $table->foreignId('input_media_id')->nullable()->constrained('media_files')->nullOnDelete();
            $table->foreignId('preview_media_id')->nullable()->constrained('media_files')->nullOnDelete();
            $table->foreignId('result_media_id')->nullable()->constrained('media_files')->nullOnDelete();
            $table->string('provider_task_id', 120)->nullable();
            $table->unsignedSmallInteger('poll_attempts')->default(0);
            $table->string('polar_checkout_id', 64)->nullable()->index();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('error', 500)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audio_job_stems', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audio_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_file_id')->constrained('media_files')->cascadeOnDelete();
            $table->string('instrument_group', 32)->default('UNKNOWN_GROUP');
            $table->string('presence', 16)->default('NORMAL');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::table('upload_sessions', function (Blueprint $table) {
            $table->foreignId('track_id')->nullable()->change();
            $table->foreignId('audio_job_id')->nullable()->after('track_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('upload_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('audio_job_id');
        });

        Schema::dropIfExists('audio_job_stems');
        Schema::dropIfExists('audio_jobs');
    }
};
