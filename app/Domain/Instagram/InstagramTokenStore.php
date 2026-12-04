<?php

namespace App\Domain\Instagram;

use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Yenilenen token ayarlar tablosunda şifreli tutulur ve .env'deki ilk token'ın
 * önüne geçer. .env'e yeni bir token yazılırsa (ör. hesap değişince) o kullanılır.
 */
class InstagramTokenStore
{
    private const TOKEN = 'instagram_token';

    private const SOURCE = 'instagram_token_source';

    private const REFRESHED_AT = 'instagram_token_refreshed_at';

    /** Token 60 gün geçerli; haftalık yenileme süresi dolmadan bolca pay bırakır. */
    private const REFRESH_EVERY_DAYS = 7;

    public function __construct(
        private readonly Settings $settings,
        private readonly string $configured,
    ) {}

    public function token(): string
    {
        $stored = (string) $this->settings->get(self::TOKEN);

        if ($stored !== '' && $this->settings->get(self::SOURCE) === $this->fingerprint($this->configured)) {
            try {
                return Crypt::decryptString($stored);
            } catch (Throwable) {
                // APP_KEY değiştiyse .env'deki token'a dönülür.
            }
        }

        return $this->configured;
    }

    public function store(string $token): void
    {
        $this->settings->put([
            self::TOKEN => Crypt::encryptString($token),
            self::SOURCE => $this->fingerprint($this->configured),
            self::REFRESHED_AT => CarbonImmutable::now()->toIso8601String(),
        ]);
    }

    public function refreshDue(): bool
    {
        $last = $this->settings->get(self::REFRESHED_AT);

        if (! is_string($last) || $this->settings->get(self::SOURCE) !== $this->fingerprint($this->configured)) {
            return true;
        }

        try {
            return CarbonImmutable::parse($last)->addDays(self::REFRESH_EVERY_DAYS)->isPast();
        } catch (Throwable) {
            return true;
        }
    }

    private function fingerprint(string $token): string
    {
        return hash('sha256', $token);
    }
}
