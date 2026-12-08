<?php

namespace App\Domain\Finance;

use App\Enums\ReportImportStatus;
use App\Models\ReportImport;
use App\Models\ReportLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * Raporlardan platforma kalan kazanç. Rapordaki tutardan önce ana dağıtıcı payı düşülür;
 * eşleşen satırların kalanından kullanıcı payları çıkınca kalan platformundur.
 * Eşleşmeyen satırların dağıtıcı sonrası tutarı kimseye yazılmadığı için ayrı gösterilir
 * (eşleştirilirse kullanıcıya ve platforma bölünür).
 */
class PlatformEarnings
{
    /**
     * @return array{gross: string, distributor: string, users: string, unmatched: string, platform: string}
     */
    public function forImport(ReportImport $import): array
    {
        return $this->breakdown(
            ReportLine::query()->where('report_import_id', $import->id)
                ->where('match_status', '!=', 'duplicate')
                ->groupBy('match_status')
                ->selectRaw('match_status, SUM(amount_usd) as gross, SUM(user_amount_usd) as users')
                ->get()
                ->map(fn ($row): array => ['matched' => $row->match_status === 'matched', 'gross' => $row->gross, 'users' => $row->users, 'cut' => $import->distributor_cut_pct])
                ->all(),
        );
    }

    /**
     * Onaylanmış raporların satış ayına göre dökümü (yeniden eskiye).
     *
     * @return list<array{month: string, gross: string, distributor: string, users: string, unmatched: string, platform: string}>
     */
    public function monthly(?int $year = null): array
    {
        $rows = ReportLine::query()
            ->join('report_imports', 'report_imports.id', '=', 'report_lines.report_import_id')
            ->where('report_imports.status', ReportImportStatus::Approved)
            ->where('report_lines.match_status', '!=', 'duplicate')
            ->whereNotNull('report_lines.sales_month')
            ->when($year !== null, fn ($query) => $query->whereBetween('report_lines.sales_month', [$year.'-01-01', $year.'-12-31']))
            ->groupBy('report_lines.sales_month', 'report_imports.distributor_cut_pct', 'report_lines.match_status')
            ->selectRaw('report_lines.sales_month as month, report_imports.distributor_cut_pct as cut, report_lines.match_status as status, SUM(report_lines.amount_usd) as gross, SUM(report_lines.user_amount_usd) as users')
            ->get();

        return $rows->groupBy(fn ($row): string => Carbon::parse($row->month)->format('Y-m'))
            ->map(fn ($group, string $month): array => ['month' => $month, ...$this->breakdown(
                $group->map(fn ($row): array => ['matched' => $row->status === 'matched', 'gross' => $row->gross, 'users' => $row->users, 'cut' => $row->cut])->all(),
            )])
            ->sortKeysDesc()
            ->values()
            ->all();
    }

    /**
     * @param  list<array{month: string, gross: string, distributor: string, users: string, unmatched: string, platform: string}>  $months
     * @return array{gross: string, distributor: string, users: string, unmatched: string, platform: string}
     */
    public function total(array $months): array
    {
        $sum = fn (string $key): string => (string) array_reduce($months, fn (BigDecimal $carry, array $row): BigDecimal => $carry->plus($row[$key]), BigDecimal::zero())->toScale(2, RoundingMode::HalfUp);

        return ['gross' => $sum('gross'), 'distributor' => $sum('distributor'), 'users' => $sum('users'), 'unmatched' => $sum('unmatched'), 'platform' => $sum('platform')];
    }

    /**
     * @param  list<array{matched: bool, gross: mixed, users: mixed, cut: mixed}>  $parts
     * @return array{gross: string, distributor: string, users: string, unmatched: string, platform: string}
     */
    private function breakdown(array $parts): array
    {
        $gross = $distributor = $users = $unmatched = $platform = BigDecimal::zero();

        foreach ($parts as $part) {
            $amount = Money::of((string) ($part['gross'] ?? '0'));
            $cut = $amount->multipliedBy(Money::of((string) ($part['cut'] ?? '0')))->dividedBy(100, Money::LINE_SCALE, RoundingMode::HalfUp);
            $kept = $amount->minus($cut);
            $gross = $gross->plus($amount);
            $distributor = $distributor->plus($cut);

            if ($part['matched']) {
                $toUsers = Money::of((string) ($part['users'] ?? '0'));
                $users = $users->plus($toUsers);
                $platform = $platform->plus($kept->minus($toUsers));
            } else {
                $unmatched = $unmatched->plus($kept);
            }
        }

        $scale = fn (BigDecimal $value): string => (string) $value->toScale(2, RoundingMode::HalfUp);

        return ['gross' => $scale($gross), 'distributor' => $scale($distributor), 'users' => $scale($users), 'unmatched' => $scale($unmatched), 'platform' => $scale($platform)];
    }
}
