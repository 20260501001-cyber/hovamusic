<?php

namespace App\Domain\Media;

interface LoudnessMeter
{
    /**
     * Ölçülemezse null döner; ses kalitesi raporu isteğe bağlıdır.
     */
    public function measure(string $absolutePath): ?LoudnessResult;
}
