<?php

namespace App\Domain\Studio;

/**
 * Testler için: ağa çıkmaz; sonuç adresleri ve indirme içeriği elle verilir.
 */
class FakeAiAudioService implements AiAudioService
{
    public bool $available = true;

    public bool $ready = true;

    public int $finals = 0;

    public string $content = 'RIFF0000WAVEfmt ';

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function startMasterPreview(string $path, string $style, string $loudness): string
    {
        return 'master-task';
    }

    public function fetchMasterPreview(string $taskId): ?string
    {
        return $this->ready ? 'https://cdn.example.test/preview.wav' : null;
    }

    public function fetchFinalMaster(string $taskId): ?string
    {
        $this->finals++;

        return $this->ready ? 'https://cdn.example.test/final.wav' : null;
    }

    public function startMixPreview(array $stems, string $style, string $loudness): string
    {
        return 'mix-task';
    }

    public function fetchMixPreview(string $taskId): ?string
    {
        return $this->ready ? 'https://cdn.example.test/mix-preview.wav' : null;
    }

    public function fetchFinalMix(string $taskId, array $stems, string $loudness): ?string
    {
        $this->finals++;

        return $this->ready ? 'https://cdn.example.test/mix.wav' : null;
    }

    public function download(string $url, string $destination): void
    {
        file_put_contents($destination, $this->content);
    }
}
