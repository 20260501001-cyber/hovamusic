<?php

namespace App\Domain\Stats;

use App\Enums\ReleaseStatus;
use App\Models\Release;
use App\Models\StreamStat;
use App\Models\Track;
use App\Models\User;
use App\Support\Images\Canvas;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Yıl özeti ("Hova Wrapped"): onaylanmış raporlara yansıyan dinlenmelerden yıllık
 * özet ve paylaşılabilir hikâye görseli. Görselde gelir yer almaz.
 */
class YearInReview
{
    /**
     * @return list<int>
     */
    public function years(User $user): array
    {
        return StreamStat::query()
            ->where('user_id', $user->id)
            ->where('quantity', '>', 0)
            ->pluck('month')
            ->map(fn ($month): int => (int) CarbonImmutable::parse($month)->format('Y'))
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    /**
     * @return array{year: int, streams: int, revenue: string, first_month: ?CarbonImmutable, last_month: ?CarbonImmutable, months: int, top_tracks: list<array{title: string, artist: string, streams: int, cover: ?string}>, platforms: list<array{name: string, streams: int, share: int}>, countries: list<array{name: string, streams: int}>, releases: int}|null
     */
    public function summary(User $user, int $year): ?array
    {
        $base = fn () => StreamStat::query()
            ->where('user_id', $user->id)
            ->whereBetween('month', ["{$year}-01-01", "{$year}-12-31"]);

        $streams = (int) $base()->sum('quantity');

        if ($streams <= 0) {
            return null;
        }

        $months = $base()->distinct()->pluck('month')->map(fn ($m): CarbonImmutable => CarbonImmutable::parse($m))->sort()->values();

        $topTracks = $base()->whereNotNull('track_id')
            ->groupBy('track_id')->selectRaw('track_id, SUM(quantity) as total')
            ->orderByDesc('total')->limit(5)->get();
        $tracks = Track::query()->whereIn('id', $topTracks->pluck('track_id'))->with(['release.cover', 'release.artists'])->get()->keyBy('id');

        $platforms = $base()->whereNotNull('platform')
            ->groupBy('platform')->selectRaw('platform, SUM(quantity) as total')
            ->orderByDesc('total')->limit(5)->get();

        $countries = $base()->whereNotNull('country')->where('country', '!=', '')
            ->groupBy('country')->selectRaw('country, SUM(quantity) as total')
            ->orderByDesc('total')->limit(5)->get();

        return [
            'year' => $year,
            'streams' => $streams,
            'revenue' => (string) BigDecimal::of((string) $base()->sum('revenue_usd'))->toScale(2, RoundingMode::Down),
            'first_month' => $months->first(),
            'last_month' => $months->last(),
            'months' => $months->count(),
            'top_tracks' => $topTracks->map(function ($row) use ($tracks): ?array {
                $track = $tracks[$row->track_id] ?? null;

                return $track === null ? null : [
                    'title' => $track->title,
                    'artist' => (string) $track->release?->artistLine(),
                    'streams' => (int) $row->total,
                    'cover' => $track->release?->cover?->isValid() ? $track->release->cover->absolutePath() : null,
                ];
            })->filter()->values()->all(),
            'platforms' => $platforms->map(fn ($row): array => [
                'name' => (string) $row->platform,
                'streams' => (int) $row->total,
                'share' => (int) round(100 * (int) $row->total / $streams),
            ])->all(),
            'countries' => $countries->map(fn ($row): array => ['name' => (string) $row->country, 'streams' => (int) $row->total])->all(),
            'releases' => Release::query()->where('user_id', $user->id)
                ->whereIn('status', [ReleaseStatus::Delivered, ReleaseStatus::Live])
                ->whereYear('release_date', $year)->count(),
        ];
    }

    /**
     * Instagram hikâyesi boyutunda (1080x1920) paylaşım görseli.
     *
     * @param  array<string, mixed>  $summary
     */
    public function storyImage(User $user, array $summary): string
    {
        $w = 1080;
        $h = 1920;
        $c = new Canvas($w, $h);
        $pad = 96;

        // Üstte vurgu bandı ve büyük yıl.
        $c->rect(0, 0, $w, 12, 'accent');
        $c->text('HOVA MUSIC', $pad, 190, 28, 'accent_tint');
        $c->text(__('stats.wrapped.image_title', ['year' => $summary['year']]), $pad, 300, 72, 'ink', $w - 2 * $pad, 2);
        $c->text($user->name, $pad, 400, 32, 'muted', $w - 2 * $pad, 1);

        // Toplam dinlenme.
        $c->text(__('stats.wrapped.total_streams'), $pad, 560, 28, 'muted');
        $c->text(number_format($summary['streams'], 0, ',', '.'), $pad, 700, 120, 'ink');

        // En çok dinlenen parça ve kapağı.
        $y = 820;
        if (($top = $summary['top_tracks'][0] ?? null) !== null) {
            $c->text(__('stats.wrapped.top_track'), $pad, $y, 28, 'muted');
            $size = 280;

            if ($top['cover'] === null || ! $c->placeSquare($top['cover'], $pad, $y + 40, $size)) {
                $c->rect($pad, $y + 40, $pad + $size, $y + 40 + $size, 'surface');
            }

            $c->text($top['title'], $pad + $size + 48, $y + 120, 48, 'ink', $w - 2 * $pad - $size - 48, 3);
            $c->text(number_format($top['streams'], 0, ',', '.').' '.__('stats.wrapped.streams_unit'), $pad + $size + 48, $y + 300, 30, 'accent_tint');
            $y += 40 + $size + 110;
        }

        // Platformlar.
        if ($summary['platforms'] !== []) {
            $c->text(__('stats.wrapped.platforms'), $pad, $y, 28, 'muted');
            $y += 70;

            foreach (array_slice($summary['platforms'], 0, 3) as $platform) {
                $barMax = $w - 2 * $pad;
                $c->rect($pad, $y - 34, $pad + $barMax, $y + 14, 'surface');
                $c->rect($pad, $y - 34, $pad + max(8, (int) ($barMax * $platform['share'] / 100)), $y + 14, 'accent');
                $c->text($platform['name'].'  %'.$platform['share'], $pad + 20, $y + 2, 26, 'ink', $barMax - 40, 1);
                $y += 80;
            }
        }

        // En çok dinlenen ülkeler.
        if (($summary['countries'] ?? []) !== []) {
            $y += 50;
            $c->text(__('stats.wrapped.countries'), $pad, $y, 28, 'muted');
            $c->text(implode(' · ', array_map(fn (array $country): string => $country['name'], array_slice($summary['countries'], 0, 3))), $pad, $y + 70, 40, 'ink', $w - 2 * $pad, 2);
        }

        // Alt bilgi.
        $c->text(__('stats.wrapped.footer'), $pad, $h - 120, 26, 'muted');
        $c->rect(0, $h - 12, $w, $h, 'accent');

        return $c->png();
    }
}
