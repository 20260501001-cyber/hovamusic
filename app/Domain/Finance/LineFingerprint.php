<?php

namespace App\Domain\Finance;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Rapor satırının parmak izi: satış ayı, platform, ülke, kimlikler, adlar, satış türü,
 * adet, tutar ve para birimi. Aynı dosyada birebir aynı iki satır olabileceği için
 * kaçıncı tekrar olduğu da eklenir; böylece yeni raporda yalnızca önceki raporda
 * gerçekten bulunan sayıda satır mükerrer sayılır.
 */
final class LineFingerprint
{
    private const FIELDS = ['platform', 'country', 'isrc', 'upc', 'artist_name', 'release_title', 'track_title', 'sale_type', 'currency'];

    /**
     * @param  array<string, mixed>  $line
     */
    public static function base(array $line): string
    {
        $parts = [self::month($line['sales_month'] ?? null)];

        foreach (self::FIELDS as $field) {
            $parts[] = mb_strtolower(trim((string) ($line[$field] ?? '')));
        }

        $parts[] = (string) (int) ($line['quantity'] ?? 0);
        $parts[] = self::amount($line['net_amount'] ?? '0');

        return implode('|', $parts);
    }

    public static function make(string $base, int $occurrence): string
    {
        return hash('sha256', $base.'#'.$occurrence);
    }

    private static function month(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            return Carbon::parse($value)->format('Y-m');
        } catch (Throwable) {
            return (string) $value;
        }
    }

    private static function amount(mixed $value): string
    {
        try {
            return (string) BigDecimal::of((string) $value)->toScale(10, RoundingMode::HalfUp);
        } catch (Throwable) {
            return (string) $value;
        }
    }
}
