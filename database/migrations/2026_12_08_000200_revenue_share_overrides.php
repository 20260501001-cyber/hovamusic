<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Özel anlaşma: doluysa plan oranı yerine bu oran kullanılır.
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('revenue_share_pct', 5, 2)->nullable()->after('account_type');
        });

        // Ana dağıtıcının (Believe) payı: kullanıcı payından önce rapor tutarından düşülür.
        Schema::table('report_imports', function (Blueprint $table) {
            $table->decimal('distributor_cut_pct', 5, 2)->default(0)->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('report_imports', fn (Blueprint $table) => $table->dropColumn('distributor_cut_pct'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('revenue_share_pct'));
    }
};
