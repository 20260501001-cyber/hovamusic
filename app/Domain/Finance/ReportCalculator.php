<?php

namespace App\Domain\Finance;

use App\Enums\ReleaseStatus;
use App\Enums\ReportImportStatus;
use App\Models\MatchRule;
use App\Models\Release;
use App\Models\ReportImport;
use App\Models\ReportLine;
use App\Models\Track;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Raporun satırlarını eşleştirir ve hesaplar; sonucu önizleme olarak saklar.
 *
 * Önce onaylanmış başka bir raporda birebir bulunan satırlar "mükerrer" işaretlenir ve
 * hiçbir hesaba girmez (aynı satış ikinci kez bakiyeye yazılmaz).
 *
 * Eşleştirme sırası: ISRC (parça), UPC (yayın), admin'in elle yaptığı eşleştirmeler
 * (ISRC, UPC, "sanatçı | parça adı" ya da albüm adı anahtarıyla), son olarak albüm
 * adının dağıtılmış tek bir yayınla birebir eşleşmesi.
 *
 * Kullanıcı payı = net gelir × USD kuru × (100 − ana dağıtıcı payı) % × kullanıcının
 * gelir payı % (özel anlaşma ya da satış ayındaki plan).
 */
class ReportCalculator
{
    private const CHUNK = 500;

    /**
     * @var array<string, array{track_id: int|null, release_id: int, user_id: int}|null>
     */
    private array $matches = [];

    /**
     * Dağıtılmış yayınların normalize adları → [yayın kimliği, kullanıcı] listesi.
     *
     * @var array<string, list<array{id: int, user_id: int}>>|null
     */
    private ?array $releaseTitles = null;

    public function __construct(
        private readonly ShareResolver $shares,
        private readonly FxRates $rates,
    ) {}

    public function calculate(ReportImport $import): ReportImport
    {
        $this->matches = [];
        $this->releaseTitles = null;
        $duplicates = $this->markDuplicates($import);
        $missingRates = [];
        $noPlan = [];
        $missingMonth = 0;
        $kept = BigDecimal::of(100)->minus((string) ($import->distributor_cut_pct ?? '0'));

        ReportLine::query()->where('report_import_id', $import->id)->where('match_status', '!=', 'duplicate')->orderBy('id')->chunkById(self::CHUNK, function ($lines) use (&$missingRates, &$noPlan, &$missingMonth, $kept): void {
            DB::transaction(function () use ($lines, &$missingRates, &$noPlan, &$missingMonth, $kept): void {
                foreach ($lines as $line) {
                    /** @var ReportLine $line */
                    $match = $this->match($line);
                    $period = $line->sales_month?->format('Y-m');

                    if ($period === null) {
                        $missingMonth++;
                    }

                    $rate = $period !== null && $line->currency !== null ? $this->rates->toUsd($line->currency, $period) : null;

                    if ($rate === null && $period !== null) {
                        $missingRates[($line->currency ?? '?').' '.$period] = true;
                    }

                    $amountUsd = $rate !== null ? Money::line(Money::of((string) $line->net_amount)->multipliedBy($rate)) : null;
                    $share = null;
                    $userAmount = null;

                    if ($match !== null && $line->sales_month !== null) {
                        $share = $this->shares->shareFor($match['user_id'], Carbon::instance($line->sales_month));

                        if ($share === null) {
                            $noPlan[$match['user_id']] = true;
                        }

                        $userAmount = $amountUsd !== null
                            ? Money::line($amountUsd->multipliedBy($kept)->multipliedBy(BigDecimal::of($share ?? '0'))->dividedBy(10000, Money::LINE_SCALE, RoundingMode::HalfUp))
                            : null;
                    }

                    $line->forceFill([
                        'match_status' => $match !== null ? 'matched' : 'unmatched',
                        'match_source' => $match['source'] ?? null,
                        'track_id' => $match['track_id'] ?? null,
                        'release_id' => $match['release_id'] ?? null,
                        'user_id' => $match['user_id'] ?? null,
                        'share_pct' => $share,
                        'fx_rate' => $rate !== null ? (string) $rate->toScale(8, RoundingMode::HalfUp) : null,
                        'amount_usd' => $amountUsd !== null ? (string) $amountUsd : null,
                        'user_amount_usd' => $userAmount !== null ? (string) $userAmount : null,
                    ])->save();
                }
            });
        });

        return $this->summarize($import, array_keys($missingRates), array_keys($noPlan), $missingMonth, $duplicates);
    }

    /**
     * Onaylanmış raporlarda birebir bulunan satırları mükerrer işaretler; sayısını döndürür.
     */
    public function markDuplicates(ReportImport $import): int
    {
        ReportLine::query()->where('report_import_id', $import->id)->where('match_status', 'duplicate')
            ->update(['match_status' => 'unmatched', 'match_source' => null]);

        $count = 0;

        ReportLine::query()->where('report_import_id', $import->id)->whereNotNull('fingerprint')->select(['id', 'fingerprint'])
            ->chunkById(self::CHUNK, function ($lines) use ($import, &$count): void {
                $existing = ReportLine::query()
                    ->whereIn('fingerprint', $lines->pluck('fingerprint'))
                    ->where('report_import_id', '!=', $import->id)
                    ->whereHas('import', fn ($query) => $query->where('status', ReportImportStatus::Approved))
                    ->distinct()
                    ->pluck('fingerprint')
                    ->flip();

                $ids = $lines->filter(fn (ReportLine $line): bool => isset($existing[$line->fingerprint]))->pluck('id');

                if ($ids->isNotEmpty()) {
                    ReportLine::query()->whereIn('id', $ids)->update([
                        'match_status' => 'duplicate', 'match_source' => null, 'track_id' => null, 'release_id' => null, 'user_id' => null,
                        'share_pct' => null, 'fx_rate' => null, 'amount_usd' => null, 'user_amount_usd' => null,
                    ]);
                    $count += $ids->count();
                }
            });

        return $count;
    }

    /**
     * Hesaplamadan sonra onaylanan başka bir raporla çakışan (yeni mükerrer olmuş) satır sayısı.
     */
    public function newDuplicates(ReportImport $import): int
    {
        return ReportLine::query()
            ->where('report_import_id', $import->id)
            ->where('match_status', '!=', 'duplicate')
            ->whereNotNull('fingerprint')
            ->whereIn('fingerprint', ReportLine::query()
                ->select('fingerprint')
                ->where('report_import_id', '!=', $import->id)
                ->whereNotNull('fingerprint')
                ->whereIn('report_import_id', ReportImport::query()->select('id')->where('status', ReportImportStatus::Approved)))
            ->count();
    }

    /**
     * @param  list<string>  $missingRates
     * @param  list<int>  $usersWithoutPlan
     */
    private function summarize(ReportImport $import, array $missingRates, array $usersWithoutPlan, int $missingMonth, int $duplicates = 0): ReportImport
    {
        $lines = ReportLine::query()->where('report_import_id', $import->id)->where('match_status', '!=', 'duplicate');
        $periods = (clone $lines)->whereNotNull('sales_month')->distinct()->pluck('sales_month')
            ->map(fn ($month): string => Carbon::parse($month)->format('Y-m'))->unique()->sort()->values()->all();

        $byCurrency = (clone $lines)->groupBy('currency')->selectRaw('currency, SUM(net_amount) as total')->pluck('total', 'currency')
            ->map(fn ($total): string => (string) Money::of((string) $total)->toScale(2, RoundingMode::HalfUp))->all();

        $matched = (clone $lines)->where('match_status', 'matched');
        $unmatched = (clone $lines)->where('match_status', 'unmatched');

        $blocking = [];

        if ($missingRates !== []) {
            $blocking[] = __('finance.import.warnings.missing_rates', ['rates' => implode(', ', $missingRates)]);
        }

        if ($missingMonth > 0) {
            $blocking[] = __('finance.import.warnings.missing_month', ['count' => $missingMonth]);
        }

        $conflicts = $this->periodConflicts($import, $periods);

        if ($conflicts !== []) {
            $blocking[] = __('finance.import.warnings.period_conflict', ['periods' => implode(', ', $conflicts)]);
        }

        $notes = [];
        $unmatchedCount = (clone $unmatched)->count();

        if ($unmatchedCount > 0) {
            $notes[] = __('finance.import.warnings.unmatched', ['count' => $unmatchedCount]);
        }

        if ($duplicates > 0) {
            $notes[] = __('finance.import.warnings.duplicates', ['count' => $duplicates]);
        }

        if ($usersWithoutPlan !== []) {
            $notes[] = __('finance.import.warnings.no_plan', ['count' => count($usersWithoutPlan)]);
        }

        $import->forceFill([
            'status' => ReportImportStatus::Preview,
            'periods' => $periods,
            'matched_count' => (clone $matched)->count(),
            'unmatched_count' => $unmatchedCount,
            'totals' => [
                'net_by_currency' => $byCurrency,
                'amount_usd' => $this->sum(clone $lines, 'amount_usd'),
                'matched_usd' => $this->sum(clone $matched, 'amount_usd'),
                'unmatched_usd' => $this->sum(clone $unmatched, 'amount_usd'),
                'users_usd' => $this->sum(clone $matched, 'user_amount_usd'),
                'distributor_cut_pct' => (string) $import->distributor_cut_pct,
                'distributor_usd' => (string) Money::of($this->sum(clone $lines, 'amount_usd'))->multipliedBy((string) $import->distributor_cut_pct)->dividedBy(100, 6, RoundingMode::HalfUp),
                'users' => (clone $matched)->distinct()->count('user_id'),
                'quantity' => (int) (clone $lines)->sum('quantity'),
                'duplicates' => $duplicates,
            ],
            'warnings' => ['blocking' => $blocking, 'notes' => $notes],
        ])->save();

        return $import;
    }

    /**
     * Aynı dönem başka bir raporla işlendiyse (önizlemede ya da onaylı) çakışma vardır.
     *
     * @param  list<string>  $periods
     * @return list<string>
     */
    public function periodConflicts(ReportImport $import, array $periods): array
    {
        if ($periods === []) {
            return [];
        }

        return ReportImport::query()
            ->whereKeyNot($import->id)
            ->whereIn('status', [ReportImportStatus::Preview->value, ReportImportStatus::Approved->value])
            ->get(['periods'])
            ->flatMap(fn (ReportImport $other): array => array_values(array_intersect($periods, $other->periods ?? [])))
            ->unique()->sort()->values()->all();
    }

    private function sum(mixed $query, string $column): string
    {
        return (string) Money::of((string) ($query->sum($column) ?? '0'))->toScale(6, RoundingMode::HalfUp);
    }

    /**
     * @return array{track_id: int|null, release_id: int, user_id: int, source: string}|null
     */
    private function match(ReportLine $line): ?array
    {
        $candidates = array_filter([
            $line->isrc ? ['isrc', $line->isrc] : null,
            $line->upc ? ['upc', $line->upc] : null,
            ['title', self::titleKey($line->artist_name, $line->track_title)],
            ['release', self::releaseKey($line->release_title)],
        ]);

        foreach ($candidates as [$type, $key]) {
            if ($key === null) {
                continue;
            }

            $cacheKey = $type.':'.$key;

            if (! array_key_exists($cacheKey, $this->matches)) {
                $this->matches[$cacheKey] = $this->lookup($type, $key);
            }

            if ($this->matches[$cacheKey] !== null) {
                return $this->matches[$cacheKey];
            }
        }

        return null;
    }

    /**
     * @return array{track_id: int|null, release_id: int, user_id: int, source: string}|null
     */
    private function lookup(string $type, string $key): ?array
    {
        if ($type === 'isrc') {
            $track = Track::query()->with('release:id,user_id')->where('isrc', $key)->orderByDesc('id')->first();

            if ($track?->release !== null) {
                return ['track_id' => $track->id, 'release_id' => $track->release_id, 'user_id' => $track->release->user_id, 'source' => 'isrc'];
            }
        }

        if ($type === 'upc') {
            $release = Release::withTrashed()->where('upc', $key)->orderByDesc('id')->first(['id', 'user_id']);

            if ($release !== null) {
                return ['track_id' => null, 'release_id' => $release->id, 'user_id' => $release->user_id, 'source' => 'upc'];
            }
        }

        $rule = MatchRule::query()->where('key_type', $type)->where('key', $key)->first();

        if ($rule === null && $type === 'release') {
            return $this->releaseByTitle($key);
        }

        if ($rule !== null) {
            $release = $rule->track_id !== null
                ? Track::query()->find($rule->track_id)?->release()->withTrashed()->first(['id', 'user_id'])
                : Release::withTrashed()->find($rule->release_id, ['id', 'user_id']);

            if ($release !== null) {
                return ['track_id' => $rule->track_id, 'release_id' => $release->id, 'user_id' => $release->user_id, 'source' => 'rule'];
            }
        }

        return null;
    }

    /**
     * Albüm adı anahtarı: büyük/küçük harf, Türkçe karakter (I/ı/İ, ş, ğ…), boşluk ve
     * noktalama farkları yok sayılır ("YARIMKESIKLER" = "Yarımkesikler").
     */
    public static function releaseKey(?string $title): ?string
    {
        if (blank($title)) {
            return null;
        }

        $ascii = Str::ascii(strtr((string) $title, ['ı' => 'i', 'İ' => 'i', 'I' => 'i']));
        $key = preg_replace('/[^a-z0-9]+/', '', strtolower($ascii)) ?? '';

        return $key !== '' ? mb_substr($key, 0, 255) : null;
    }

    /**
     * Albüm adı dağıtılmış (teslim edilmiş, yayında ya da kaldırılmış) tek bir yayınla
     * eşleşiyorsa o yayın; aynı adlı birden çok yayın varsa elle eşleştirme beklenir.
     *
     * @return array{track_id: null, release_id: int, user_id: int, source: string}|null
     */
    private function releaseByTitle(string $key): ?array
    {
        if ($this->releaseTitles === null) {
            $this->releaseTitles = [];

            Release::withTrashed()
                ->whereIn('status', [ReleaseStatus::Delivered, ReleaseStatus::Live, ReleaseStatus::TakedownRequested, ReleaseStatus::TakenDown])
                ->select(['id', 'user_id', 'title', 'version'])
                ->chunkById(1000, function ($releases): void {
                    foreach ($releases as $release) {
                        $titles = array_unique(array_filter([
                            self::releaseKey($release->title),
                            $release->version ? self::releaseKey($release->title.' '.$release->version) : null,
                        ]));

                        foreach ($titles as $title) {
                            $this->releaseTitles[$title][$release->id] = ['id' => $release->id, 'user_id' => $release->user_id];
                        }
                    }
                });
        }

        $candidates = array_values($this->releaseTitles[$key] ?? []);

        if (count($candidates) !== 1) {
            return null;
        }

        // Tek parçalı yayında gelir doğrudan parçaya yazılır (parça istatistiği ve gelir paylaşımı için).
        $tracks = Track::query()->where('release_id', $candidates[0]['id'])->limit(2)->pluck('id');

        return [
            'track_id' => $tracks->count() === 1 ? (int) $tracks->first() : null,
            'release_id' => $candidates[0]['id'],
            'user_id' => $candidates[0]['user_id'],
            'source' => 'album',
        ];
    }

    public static function titleKey(?string $artist, ?string $title): ?string
    {
        if (blank($title)) {
            return null;
        }

        $normalize = fn (?string $value): string => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value) ?? ''));

        return mb_substr($normalize($artist).' | '.$normalize($title), 0, 255);
    }
}
