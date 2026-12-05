<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_files', function (Blueprint $table) {
            $table->decimal('loudness_lufs', 5, 1)->nullable()->after('duration_ms');
            $table->decimal('loudness_range_lu', 5, 1)->nullable()->after('loudness_lufs');
            $table->decimal('true_peak_dbtp', 5, 1)->nullable()->after('loudness_range_lu');
        });
    }

    public function down(): void
    {
        Schema::table('media_files', function (Blueprint $table) {
            $table->dropColumn(['loudness_lufs', 'loudness_range_lu', 'true_peak_dbtp']);
        });
    }
};
