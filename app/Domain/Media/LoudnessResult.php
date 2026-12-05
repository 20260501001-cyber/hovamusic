<?php

namespace App\Domain\Media;

/**
 * EBU R128 ölçümü: entegre ses yüksekliği (LUFS), ses yüksekliği aralığı (LU) ve
 * gerçek tepe (dBTP). Değerler bir ondalıkla, metin olarak tutulur.
 */
final readonly class LoudnessResult
{
    public function __construct(
        public string $integratedLufs,
        public ?string $rangeLu,
        public ?string $truePeakDbtp,
    ) {}
}
