<?php

namespace App\Enums;

/**
 * Stüdyo işi: Draft (mix: kanallar yükleniyor) → Queued → Processing →
 * temel mastering için Done; yapay zekâ için PreviewReady → (ödeme) Paid →
 * Processing → Done. Her adım Failed ile bitebilir.
 */
enum AudioJobStatus: string
{
    case Draft = 'draft';
    case Queued = 'queued';
    case Processing = 'processing';
    case PreviewReady = 'preview_ready';
    case Paid = 'paid';
    case Done = 'done';
    case Failed = 'failed';

    public function label(): string
    {
        return __('studio.statuses.'.$this->value);
    }

    public function isWorking(): bool
    {
        return in_array($this, [self::Queued, self::Processing, self::Paid], true);
    }
}
