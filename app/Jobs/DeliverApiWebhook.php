<?php

namespace App\Jobs;

use App\Domain\Api\WebhookDispatcher;
use App\Models\ApiWebhookDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Webhook gönderimi; başarısızsa 1 dk, 5 dk, 30 dk, 2 sa, 6 sa sonra yeniden denenir.
 */
class DeliverApiWebhook implements ShouldQueue
{
    use Queueable;

    private const BACKOFF = [60, 300, 1800, 7200, 21600];

    public int $tries = 1;

    public function __construct(public ApiWebhookDelivery $delivery) {}

    public function handle(WebhookDispatcher $webhooks): void
    {
        $this->delivery->refresh();

        if ($this->delivery->status !== ApiWebhookDelivery::PENDING) {
            return;
        }

        if (! $webhooks->attempt($this->delivery)) {
            $delay = self::BACKOFF[min($this->delivery->attempts - 1, count(self::BACKOFF) - 1)];
            self::dispatch($this->delivery)->delay(now()->addSeconds($delay));
        }
    }
}
