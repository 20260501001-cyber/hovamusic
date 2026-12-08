<?php

use App\Domain\Finance\LineFingerprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_lines', function (Blueprint $table) {
            $table->char('fingerprint', 64)->nullable()->after('raw')->index();
        });

        // Mevcut satırların parmak izi: aynı satır sonraki raporda gelirse tekrar işlenmesin.
        $seen = [];
        DB::table('report_lines')->orderBy('report_import_id')->orderBy('id')->chunk(1000, function ($lines) use (&$seen): void {
            foreach ($lines as $line) {
                $base = LineFingerprint::base((array) $line);
                $key = $line->report_import_id.':'.$base;
                $seen[$key] = ($seen[$key] ?? 0) + 1;
                DB::table('report_lines')->where('id', $line->id)->update(['fingerprint' => LineFingerprint::make($base, $seen[$key])]);
            }
        });

        // Believe Backstage'in Türkçe CSV raporu: ISRC/UPC yok, eşleştirme albüm adıyla.
        // Yüklemede seçilen eşleştirme dosyaya uymazsa uyan eşleştirme kendiliğinden seçilir.
        DB::table('report_mappings')->insert([
            'name' => 'Believe Backstage (Türkçe CSV)',
            'is_default' => false,
            'header_row' => 1,
            'delimiter' => ';',
            'decimal_separator' => ',',
            'default_currency' => null,
            'columns' => json_encode([
                'sales_month' => 'Satış Ayı',
                'platform' => 'Platform',
                'release_title' => 'Albüm adı',
                'quantity' => 'Miktar',
                'net_amount' => 'Net Gelir',
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('report_mappings')->where('name', 'Believe Backstage (Türkçe CSV)')->delete();

        Schema::table('report_lines', function (Blueprint $table) {
            $table->dropIndex(['fingerprint']);
            $table->dropColumn('fingerprint');
        });
    }
};
