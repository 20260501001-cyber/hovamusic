<?php

namespace App\Domain\Splits;

use App\Domain\Finance\Money;
use App\Enums\SplitStatus;
use App\Models\ReportImport;
use App\Models\ReportLine;
use App\Models\TrackSplit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Onaylanan rapordaki parça kazançlarından kabul edilmiş paylar. Pay aşağı yuvarlanır;
 * küsurat yayın sahibinde kalır, böylece toplam rapor tutarı değişmez. Yalnızca
 * pozitif parça toplamları paylaştırılır (iade ve düzeltmeler sahipte kalır).
 */
class SplitAllocator
{
    /**
     * @return list<array{split: TrackSplit, owner_id: int, recipient_id: int, amount: BigDecimal}>
     */
    public function allocate(ReportImport $import): array
    {
        $splits = TrackSplit::query()
            ->where('status', SplitStatus::Accepted)
            ->whereNotNull('recipient_id')
            ->whereIn('track_id', ReportLine::query()
                ->select('track_id')
                ->where('report_import_id', $import->id)
                ->where('match_status', 'matched')
                ->whereNotNull('track_id'))
            ->with('track')
            ->get();

        if ($splits->isEmpty()) {
            return [];
        }

        $totals = ReportLine::query()
            ->where('report_import_id', $import->id)
            ->where('match_status', 'matched')
            ->whereIn('track_id', $splits->pluck('track_id')->unique())
            ->groupBy('user_id', 'track_id')
            ->selectRaw('user_id, track_id, SUM(user_amount_usd) as total')
            ->get()
            ->mapWithKeys(fn ($row): array => [$row->user_id.':'.$row->track_id => Money::ledger((string) $row->total)]);

        $allocations = [];

        foreach ($splits as $split) {
            // Kazanç, paylaşımı açan hesaba yazılmış olmalı (yayın sahibi değiştiyse uygulanmaz).
            $total = $totals[$split->owner_id.':'.$split->track_id] ?? null;

            if ($total === null || ! $total->isPositive()) {
                continue;
            }

            $amount = $total->multipliedBy((string) $split->share_pct)
                ->dividedBy(100, Money::LEDGER_SCALE, RoundingMode::Down);

            if ($amount->isPositive()) {
                $allocations[] = ['split' => $split, 'owner_id' => $split->owner_id, 'recipient_id' => (int) $split->recipient_id, 'amount' => $amount];
            }
        }

        return $allocations;
    }
}
