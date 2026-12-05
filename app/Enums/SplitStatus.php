<?php

namespace App\Enums;

enum SplitStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Ended = 'ended';

    public function label(): string
    {
        return __('splits.statuses.'.$this->value);
    }

    /**
     * Payı ayrılmış sayılır: toplam yüzde sınırına dahil.
     */
    public function isActive(): bool
    {
        return $this === self::Pending || $this === self::Accepted;
    }
}
