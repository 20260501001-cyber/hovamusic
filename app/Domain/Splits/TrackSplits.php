<?php

namespace App\Domain\Splits;

use App\Enums\SplitStatus;
use App\Models\Track;
use App\Models\TrackSplit;
use App\Models\User;
use App\Notifications\SplitAnswered;
use App\Notifications\SplitInvitation;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Gelir paylaşımı davetleri. Bir parçada bekleyen ve kabul edilmiş payların toplamı
 * %100'ü geçemez. Kabul edilen pay yalnızca sonraki rapor onaylarında uygulanır;
 * bitirilen pay geçmiş kayıtları değiştirmez.
 */
class TrackSplits
{
    public const MAX_PER_TRACK = 10;

    /**
     * @throws SplitRejected
     */
    public function invite(User $owner, Track $track, string $email, string $sharePct): TrackSplit
    {
        $email = trim($email);
        $share = BigDecimal::of($sharePct)->toScale(2);

        if (hash_equals(TrackSplit::hash($owner->email), TrackSplit::hash($email))) {
            throw new SplitRejected(__('splits.errors.self'));
        }

        return DB::transaction(function () use ($owner, $track, $email, $share): TrackSplit {
            Track::query()->whereKey($track->id)->lockForUpdate()->value('id');
            $active = TrackSplit::query()->where('track_id', $track->id)
                ->whereIn('status', [SplitStatus::Pending, SplitStatus::Accepted])
                ->get();

            if ($active->count() >= self::MAX_PER_TRACK) {
                throw new SplitRejected(__('splits.errors.too_many', ['max' => self::MAX_PER_TRACK]));
            }

            if ($active->contains(fn (TrackSplit $split): bool => $split->email_hash === TrackSplit::hash($email))) {
                throw new SplitRejected(__('splits.errors.duplicate'));
            }

            $used = $active->reduce(fn (BigDecimal $sum, TrackSplit $split): BigDecimal => $sum->plus((string) $split->share_pct), BigDecimal::zero());

            if ($used->plus($share)->isGreaterThan(100)) {
                throw new SplitRejected(__('splits.errors.over', ['left' => (string) BigDecimal::of(100)->minus($used)->toScale(2)->strippedOfTrailingZeros()]));
            }

            $split = new TrackSplit([
                'track_id' => $track->id,
                'email' => $email,
                'email_hash' => TrackSplit::hash($email),
                'share_pct' => (string) $share,
            ]);
            $split->owner()->associate($owner);
            $split->status = SplitStatus::Pending;
            $split->save();

            DB::afterCommit(fn () => Notification::route('mail', $email)->notify(new SplitInvitation($split)));

            return $split;
        });
    }

    /**
     * @throws SplitRejected
     */
    public function answer(TrackSplit $split, User $user, bool $accept): TrackSplit
    {
        return DB::transaction(function () use ($split, $user, $accept): TrackSplit {
            $split = TrackSplit::query()->whereKey($split->id)->lockForUpdate()->firstOrFail();

            if ($split->status !== SplitStatus::Pending || ! $split->isFor($user)) {
                throw new SplitRejected(__('splits.errors.not_pending'));
            }

            if ($user->hasVerifiedEmail() === false) {
                throw new SplitRejected(__('splits.errors.verify'));
            }

            $split->forceFill($accept
                ? ['status' => SplitStatus::Accepted, 'recipient_id' => $user->id, 'accepted_at' => now()]
                : ['status' => SplitStatus::Declined, 'ended_at' => now()])->save();

            DB::afterCommit(fn () => $split->owner?->notify(new SplitAnswered($split, $accept)));

            return $split;
        });
    }

    /**
     * Sahip ya da alıcı paylaşımı bitirir; sonraki raporlarda uygulanmaz.
     *
     * @throws SplitRejected
     */
    public function end(TrackSplit $split): TrackSplit
    {
        if (! $split->status->isActive()) {
            throw new SplitRejected(__('splits.errors.not_active'));
        }

        $split->forceFill(['status' => SplitStatus::Ended, 'ended_at' => now()])->save();

        return $split;
    }
}
