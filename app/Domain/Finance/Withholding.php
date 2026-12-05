<?php

namespace App\Domain\Finance;

use App\Models\TaxForm;
use App\Support\Settings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Birleşik Krallık'ta yerleşik olmayan hak sahiplerine yapılan ödemelerden gelir
 * vergisi kesintisi (stopaj). Oranlar admin ayarıdır ve varsayılanı %0'dır; muhasebe
 * görüşüne göre açılır. Birleşik Krallık mukimlerine kesinti uygulanmaz. Hak sahibi
 * çifte vergilendirmeyi önleme anlaşmasından yararlandığını beyan ettiyse anlaşma
 * oranı, etmediyse temel oran uygulanır. Kesinti brüt talep tutarı üzerinden hesaplanır.
 */
class Withholding
{
    public const UK = 'GB';

    public function __construct(private readonly Settings $settings) {}

    public function rateFor(?TaxForm $form): BigDecimal
    {
        if ($form === null) {
            return BigDecimal::zero()->toScale(2);
        }

        $data = $form->data ?? [];
        $residence = strtoupper((string) ($data['residence_country'] ?? $data['country'] ?? ''));

        if ($residence === self::UK) {
            return BigDecimal::zero()->toScale(2);
        }

        $treaty = $form->form_type->isLegacy()
            ? filled($data['treaty_country'] ?? null)
            : filled($data['treaty_claim'] ?? null);

        $rate = Money::of((string) $this->settings->get($treaty ? 'withholding_treaty_rate_pct' : 'withholding_rate_pct'));

        return $rate->isNegative() ? BigDecimal::zero()->toScale(2) : $rate->toScale(2, RoundingMode::HalfUp);
    }

    public function amount(BigDecimal $gross, BigDecimal $rate): BigDecimal
    {
        return $gross->multipliedBy($rate)->dividedBy(100, Money::PAYOUT_SCALE, RoundingMode::HalfUp);
    }
}
