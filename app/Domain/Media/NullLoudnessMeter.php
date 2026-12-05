<?php

namespace App\Domain\Media;

class NullLoudnessMeter implements LoudnessMeter
{
    public function measure(string $absolutePath): ?LoudnessResult
    {
        return null;
    }
}
