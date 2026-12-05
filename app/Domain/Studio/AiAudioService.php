<?php

namespace App\Domain\Studio;

/**
 * Yapay zekâ mastering ve mix sağlayıcısı. "fetch" yöntemleri sonuç hazır değilse
 * null döner; çağıran bir süre sonra yeniden dener.
 */
interface AiAudioService
{
    public function isAvailable(): bool;

    /**
     * @throws StudioFailed
     */
    public function startMasterPreview(string $path, string $style, string $loudness): string;

    /**
     * @throws StudioFailed
     */
    public function fetchMasterPreview(string $taskId): ?string;

    /**
     * Krediyi bu adım harcar.
     *
     * @throws StudioFailed
     */
    public function fetchFinalMaster(string $taskId): ?string;

    /**
     * @param  list<array{path: string, group: string, presence: string}>  $stems
     *
     * @throws StudioFailed
     */
    public function startMixPreview(array $stems, string $style, string $loudness): string;

    /**
     * @throws StudioFailed
     */
    public function fetchMixPreview(string $taskId): ?string;

    /**
     * Ön izlemeden sonra kanallar yeniden yüklenir (yükleme adresleri bir saat geçerlidir).
     *
     * @param  list<array{path: string, group: string, presence: string}>  $stems
     *
     * @throws StudioFailed
     */
    public function fetchFinalMix(string $taskId, array $stems, string $loudness): ?string;

    /**
     * @throws StudioFailed
     */
    public function download(string $url, string $destination): void;
}
