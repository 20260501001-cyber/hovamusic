<?php

namespace App\Domain\Billing;

use App\Enums\SubscriptionStatus;
use App\Events\PlanBecameActive;
use App\Models\Admin;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\SubscriptionActivated;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Admin'in ödeme almadan kullanıcıya plan ataması ("manual" abonelik). Polar'dan
 * gelen abonelikle aynı şekilde çalışır: plan geçmişi yazılır, bloke kazanç serbest
 * kalır. Bitiş tarihi geçince plan kendiliğinden sona erer; süresiz atama mümkündür.
 * Kullanıcının elle atanmış eski planı yenisi atanınca kapatılır.
 */
class ManualPlans
{
    public const PROVIDER = 'manual';

    public function __construct(
        private readonly PlanHistoryRecorder $history,
        private readonly AuditLogger $audit,
    ) {}

    public function assign(User $user, Plan $plan, ?CarbonInterface $until, Admin $admin, ?string $note = null): Subscription
    {
        $wasActive = $user->activeSubscription() !== null;

        $subscription = DB::transaction(function () use ($user, $plan, $until, $admin, $note): Subscription {
            $this->closeManual($user);

            $subscription = new Subscription([
                'plan_id' => $plan->id,
                'kind' => Subscription::KIND_PLAN,
                'provider' => self::PROVIDER,
                'status' => SubscriptionStatus::Active,
                'started_at' => now(),
                'current_period_start' => now(),
                'current_period_end' => $until?->endOfDay(),
                'provider_updated_at' => now(),
            ]);
            $subscription->user()->associate($user);
            $subscription->save();

            $this->history->sync($user);
            $this->audit->record('subscription.manual_assigned', $user, [
                'plan' => $plan->name,
                'until' => $until?->toDateString(),
                'note' => $note,
            ], $admin);

            return $subscription;
        });

        DB::afterCommit(function () use ($user, $subscription, $wasActive): void {
            if (! $wasActive) {
                $user->notify(new SubscriptionActivated($subscription));
            }

            event(new PlanBecameActive($user, $subscription));
        });

        return $subscription;
    }

    /**
     * Elle atanmış aktif planı hemen bitirir.
     */
    public function revoke(User $user, Admin $admin): bool
    {
        return DB::transaction(function () use ($user, $admin): bool {
            $closed = $this->closeManual($user);

            if ($closed > 0) {
                $this->history->sync($user);
                $this->audit->record('subscription.manual_revoked', $user, [], $admin);
            }

            return $closed > 0;
        });
    }

    public function activeManual(User $user): ?Subscription
    {
        return $user->subscriptions()->getQuery()->reorder()->active()
            ->where('provider', self::PROVIDER)->with('plan')->latest('id')->first();
    }

    private function closeManual(User $user): int
    {
        return $user->subscriptions()->getQuery()->reorder()->active()
            ->where('provider', self::PROVIDER)
            ->update([
                'status' => SubscriptionStatus::Canceled->value,
                'canceled_at' => now(),
                'ended_at' => now(),
                'expiry_notified_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
