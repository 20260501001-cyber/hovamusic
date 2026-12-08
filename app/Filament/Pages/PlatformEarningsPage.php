<?php

namespace App\Filament\Pages;

use App\Domain\Finance\PlatformEarnings;
use App\Enums\ReportImportStatus;
use App\Models\Admin;
use App\Models\ReportLine;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Onaylanmış raporlardan ana dağıtıcı ve kullanıcı payları düştükten sonra platforma kalan kazanç.
 */
class PlatformEarningsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-landmark';

    protected static string|UnitEnum|null $navigationGroup = 'Finans';

    protected static ?string $navigationLabel = 'Platform kazancı';

    protected static ?string $title = 'Platform kazancı';

    protected static ?string $slug = 'platform-kazanci';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.platform-earnings';

    public ?int $year = null;

    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();

        return $admin instanceof Admin && $admin->canManageFinance();
    }

    /**
     * @return list<int>
     */
    public function years(): array
    {
        return ReportLine::query()
            ->join('report_imports', 'report_imports.id', '=', 'report_lines.report_import_id')
            ->where('report_imports.status', ReportImportStatus::Approved)
            ->whereNotNull('report_lines.sales_month')
            ->distinct()
            ->pluck('report_lines.sales_month')
            ->map(fn ($month): int => Carbon::parse($month)->year)
            ->unique()->sortDesc()->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $service = app(PlatformEarnings::class);
        $months = $service->monthly($this->year);

        return [
            'years' => $this->years(),
            'months' => $months,
            'total' => $service->total($months),
        ];
    }
}
