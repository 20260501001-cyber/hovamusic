<?php

namespace App\Domain\Studio;

/**
 * Testler için: dosyayı işlemeden kopyalar.
 */
class CopyBasicMasterer implements BasicMasterer
{
    public function master(string $inputPath, string $outputPath, int $sampleRate): void
    {
        if (! copy($inputPath, $outputPath)) {
            throw new StudioFailed('Kopyalanamadı.');
        }
    }
}
