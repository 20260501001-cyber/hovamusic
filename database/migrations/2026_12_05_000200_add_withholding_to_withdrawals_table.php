<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('withdrawals', function (Blueprint $table) {
            // Talep anındaki stopaj oranı; ödeme bu oranla kesinleşir.
            $table->decimal('withholding_rate', 5, 2)->default(0)->after('estimated_fee_usd');
            $table->decimal('estimated_withholding_usd', 14, 2)->default(0)->after('withholding_rate');
            $table->decimal('withholding_usd', 14, 2)->nullable()->after('fee_usd');
        });
    }

    public function down(): void
    {
        Schema::table('withdrawals', function (Blueprint $table) {
            $table->dropColumn(['withholding_rate', 'estimated_withholding_usd', 'withholding_usd']);
        });
    }
};
