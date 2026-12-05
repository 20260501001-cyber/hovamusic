<?php

namespace App\Enums;

enum AudioJobKind: string
{
    case MasterBasic = 'master_basic';
    case MasterAi = 'master_ai';
    case MixAi = 'mix_ai';

    public function label(): string
    {
        return __('studio.kinds.'.$this->value);
    }

    public function isPaid(): bool
    {
        return $this !== self::MasterBasic;
    }

    public function isMix(): bool
    {
        return $this === self::MixAi;
    }

    /**
     * Polar ürün kimliğinin tutulduğu ayar anahtarı.
     */
    public function productSetting(): ?string
    {
        return match ($this) {
            self::MasterAi => 'studio_ai_master_product_id',
            self::MixAi => 'studio_ai_mix_product_id',
            self::MasterBasic => null,
        };
    }

    public function priceSetting(): ?string
    {
        return match ($this) {
            self::MasterAi => 'studio_ai_master_price',
            self::MixAi => 'studio_ai_mix_price',
            self::MasterBasic => null,
        };
    }
}
