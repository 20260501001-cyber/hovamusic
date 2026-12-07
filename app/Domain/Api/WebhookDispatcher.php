<?php

namespace App\Domain\Api;

use App\Jobs\DeliverApiWebhook;
use App\Models\ApiWebhook;
use App\Models\ApiWebhookDelivery;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Kullanıcının webhook adresine olay gönderimi. Gövde JSON'dur ve
 * "Hova-Signature: t=<zaman>,v1=<HMAC-SHA256(zaman.gövde)>" başlığıyla imzalanır.
 * Başarısız gönderim artan aralıklarla yeniden denenir.
 */
class WebhookDispatcher
{
    public const MAX_ATTEMPTS = 6;

    /**
     * @param  array<string, mixed>  $data
     */
    public function dispatch(User $user, string $event, array $data): ?ApiWebhookDelivery
    {
        $webhook = $user->apiWebhook()->first();

        if ($webhook === null || ! $webhook->is_active || ! $user->hasApiAccess()) {
            return null;
        }

        $delivery = new ApiWebhookDelivery;
        $delivery->user()->associate($user);
        $delivery->forceFill([
            'event' => $event,
            'payload' => [
                'id' => 'evt_'.Str::lower((string) Str::ulid()),
                'type' => $event,
                'created_at' => now()->toIso8601String(),
                'data' => $data,
            ],
            'status' => ApiWebhookDelivery::PENDING,
        ])->save();

        DeliverApiWebhook::dispatch($delivery)->afterCommit();

        return $delivery;
    }

    /**
     * Tek deneme. Başarılıysa true.
     */
    public function attempt(ApiWebhookDelivery $delivery): bool
    {
        $webhook = ApiWebhook::query()->where('user_id', $delivery->user_id)->first();

        if ($webhook === null || ! $webhook->is_active) {
            $delivery->forceFill(['status' => ApiWebhookDelivery::FAILED, 'last_error' => 'Webhook kapalı.'])->save();

            return true;
        }

        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, (string) $webhook->secret);
        $pin = WebhookUrl::pinned($webhook->url);
        $delivery->increment('attempts');

        if ($pin === null) {
            return $this->failed($delivery, $webhook, null, 'Adres herkese açık bir sunucuya çözülmüyor.');
        }

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withOptions(['curl' => [CURLOPT_RESOLVE => [$pin]]])
                ->withHeaders([
                    'Hova-Event' => $delivery->event,
                    'Hova-Delivery' => $delivery->ulid,
                    'Hova-Signature' => "t={$timestamp},v1={$signature}",
                    'User-Agent' => 'HovaMusic-Webhooks/1.0',
                ])
                ->withBody($body, 'application/json')
                ->post($webhook->url);
        } catch (ConnectionException $e) {
            return $this->failed($delivery, $webhook, null, mb_substr($e->getMessage(), 0, 250));
        }

        if ($response->successful()) {
            $delivery->forceFill(['status' => ApiWebhookDelivery::DELIVERED, 'response_status' => $response->status(), 'delivered_at' => now(), 'last_error' => null])->save();
            $webhook->forceFill(['consecutive_failures' => 0])->save();

            return true;
        }

        return $this->failed($delivery, $webhook, $response->status(), 'HTTP '.$response->status());
    }

    private function failed(ApiWebhookDelivery $delivery, ApiWebhook $webhook, ?int $status, string $error): bool
    {
        $final = $delivery->attempts >= self::MAX_ATTEMPTS;
        $delivery->forceFill([
            'status' => $final ? ApiWebhookDelivery::FAILED : ApiWebhookDelivery::PENDING,
            'response_status' => $status,
            'last_error' => $error,
        ])->save();

        $failures = $webhook->consecutive_failures + 1;
        $webhook->forceFill(['consecutive_failures' => $failures] + ($failures >= ApiWebhook::DISABLE_AFTER_FAILURES ? ['is_active' => false, 'disabled_at' => now()] : []))->save();

        return $final;
    }
}
