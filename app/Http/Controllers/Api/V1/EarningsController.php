<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Finance\Ledger;
use App\Http\Controllers\Controller;
use App\Models\Release;
use App\Models\StreamStat;
use App\Models\Track;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bakiye ve onaylanmış raporlardan dinlenme/kazanç verisi. Tutarlar USD,
 * ondalık metin olarak döner (kayan nokta kullanılmaz).
 */
class EarningsController extends Controller
{
    private const GROUPS = ['month', 'release', 'track', 'platform', 'country'];

    public function balance(Request $request, Ledger $ledger): JsonResponse
    {
        $balances = $ledger->balances($request->user());

        return response()->json(['data' => [
            'currency' => 'USD',
            'available' => (string) $balances->available->toScale(2, RoundingMode::Down),
            'blocked' => (string) $balances->blocked->toScale(2, RoundingMode::Down),
            'reserved' => (string) $balances->reserved->toScale(2, RoundingMode::Down),
        ]]);
    }

    public function stats(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m'],
            'to' => ['nullable', 'date_format:Y-m'],
            'group_by' => ['nullable', 'string', 'in:'.implode(',', self::GROUPS)],
            'release' => ['nullable', 'string', 'size:26'],
        ]);

        $to = $request->filled('to') ? CarbonImmutable::createFromFormat('!Y-m', $request->string('to')->toString()) : CarbonImmutable::now()->startOfMonth();
        $from = $request->filled('from') ? CarbonImmutable::createFromFormat('!Y-m', $request->string('from')->toString()) : $to->subMonths(11);

        if ($from->greaterThan($to) || $from->diffInMonths($to) > 35) {
            return response()->json(['error' => ['code' => 'bad_range', 'message' => __('api.errors.bad_range')]], 422);
        }

        $group = $request->string('group_by', 'month')->toString();
        $column = match ($group) {
            'release' => 'stream_stats.release_id',
            'track' => 'stream_stats.track_id',
            default => 'stream_stats.'.$group,
        };

        $rows = StreamStat::query()
            ->where('stream_stats.user_id', $request->user()->id)
            ->whereBetween('stream_stats.month', [$from->toDateString(), $to->endOfMonth()->toDateString()])
            ->when($request->filled('release'), fn ($query) => $query->whereHas('release', fn ($q) => $q->where('ulid', $request->string('release')->toString())))
            ->groupBy($column)
            ->selectRaw($column.' as grp, SUM(quantity) as streams, SUM(revenue_usd) as revenue')
            ->orderBy('grp')
            ->get();

        $labels = $this->labels($group, $rows->pluck('grp')->filter()->all());

        return response()->json(['data' => [
            'from' => $from->format('Y-m'),
            'to' => $to->format('Y-m'),
            'group_by' => $group,
            'currency' => 'USD',
            'rows' => $rows->map(fn ($row): array => [
                'key' => $labels[$row->grp]['id'] ?? ($group === 'month' ? CarbonImmutable::parse($row->grp)->format('Y-m') : $row->grp),
                'label' => $labels[$row->grp]['label'] ?? null,
                'streams' => (int) $row->streams,
                'revenue' => (string) BigDecimal::of((string) ($row->revenue ?? '0'))->toScale(4, RoundingMode::Down),
            ])->values()->all(),
        ]]);
    }

    /**
     * Yayın/parça gruplarında sıralı kimlik yerine ulid ve başlık döner.
     *
     * @param  list<mixed>  $ids
     * @return array<int|string, array{id: string, label: string}>
     */
    private function labels(string $group, array $ids): array
    {
        $model = match ($group) {
            'release' => Release::class,
            'track' => Track::class,
            default => null,
        };

        if ($model === null || $ids === []) {
            return [];
        }

        return $model::query()->whereIn('id', $ids)->get()
            ->mapWithKeys(fn ($item): array => [$item->id => ['id' => $item->ulid, 'label' => $item->displayTitle()]])
            ->all();
    }
}
