<?php

namespace App\Domain\Studio;

interface BasicMasterer
{
    /**
     * @throws StudioFailed
     */
    public function master(string $inputPath, string $outputPath, int $sampleRate): void;
}
