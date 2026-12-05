<?php

namespace App\Domain\Studio;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * RoEx Tonn API (tonn.roexaudio.com). Dosyalar önce /upload ile alınan imzalı
 * adrese yüklenir, istekte okunabilir adres kullanılır. Ön izlemeler kredi harcamaz;
 * kredi yalnızca son dosya alınırken düşer.
 */
class RoexAiAudioService implements AiAudioService
{
    private const API = 'https://tonn.roexaudio.com';

    public function __construct(private readonly string $apiKey) {}

    public function isAvailable(): bool
    {
        return $this->apiKey !== '';
    }

    public function startMasterPreview(string $path, string $style, string $loudness): string
    {
        $data = $this->post('/masteringpreview', ['masteringData' => [
            'trackData' => [['trackURL' => $this->upload($path)]],
            'musicalStyle' => $style,
            'desiredLoudness' => $loudness,
            'sampleRate' => '44100',
        ]])->json();

        return $this->taskId($data['mastering_task_id'] ?? null);
    }

    public function fetchMasterPreview(string $taskId): ?string
    {
        return $this->poll('/retrievepreviewmaster', ['masteringData' => ['masteringTaskId' => $taskId]], 'previewMasterTaskResults', 'download_url_mastered_preview');
    }

    public function fetchFinalMaster(string $taskId): ?string
    {
        return $this->poll('/retrievefinalmaster', ['masteringData' => ['masteringTaskId' => $taskId]], 'finalMasterTaskResults', 'download_url_mastered');
    }

    public function startMixPreview(array $stems, string $style, string $loudness): string
    {
        $data = $this->post('/mixpreview', ['multitrackData' => [
            'trackData' => array_map(fn (array $stem): array => [
                'trackURL' => $this->upload($stem['path']),
                'instrumentGroup' => $stem['group'],
                'presenceSetting' => $stem['presence'],
                'panPreference' => 'NO_PREFERENCE',
                'reverbPreference' => 'NONE',
            ], $stems),
            'musicalStyle' => $style,
            'returnStems' => false,
            'createMaster' => true,
            'desiredLoudness' => $loudness,
            'sampleRate' => 44100,
        ]])->json();

        return $this->taskId($data['multitrack_task_id'] ?? null);
    }

    public function fetchMixPreview(string $taskId): ?string
    {
        return $this->poll('/retrievepreviewmix', ['multitrackData' => ['multitrackTaskId' => $taskId, 'retrieveFXSettings' => false]], 'previewMixTaskResults', 'download_url_preview_mixed');
    }

    public function fetchFinalMix(string $taskId, array $stems, string $loudness): ?string
    {
        return $this->poll('/retrievefinalmix', ['applyAudioEffectsData' => [
            'multitrackTaskId' => $taskId,
            'trackData' => array_map(fn (array $stem): array => ['trackURL' => $this->upload($stem['path'])], $stems),
            'returnStems' => false,
            'createMaster' => true,
            'desiredLoudness' => $loudness,
            'sampleRate' => '44100',
        ]], 'applyAudioEffectsResults', 'download_url_mixed');
    }

    public function download(string $url, string $destination): void
    {
        if (! str_starts_with($url, 'https://')) {
            throw new StudioFailed('Sonuç adresi geçersiz.');
        }

        try {
            $response = Http::timeout(600)->withOptions(['sink' => $destination])->get($url);
        } catch (Throwable $e) {
            throw new StudioFailed('Sonuç indirilemedi: '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful() || ! is_file($destination) || filesize($destination) === 0) {
            throw new StudioFailed('Sonuç indirilemedi (HTTP '.$response->status().').');
        }
    }

    private function upload(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $type = $extension === 'flac' ? 'audio/flac' : 'audio/wav';
        $data = $this->post('/upload', ['filename' => 'hova-'.bin2hex(random_bytes(6)).'.'.$extension, 'contentType' => $type])->json();
        $signed = (string) ($data['signed_url'] ?? '');
        $readable = (string) ($data['readable_url'] ?? '');

        if ($signed === '' || $readable === '') {
            throw new StudioFailed('Yükleme adresi alınamadı.');
        }

        $handle = fopen($path, 'rb');

        try {
            $response = Http::timeout(900)->withBody(Utils::streamFor($handle), $type)->put($signed);
        } catch (Throwable $e) {
            throw new StudioFailed('Dosya yüklenemedi: '.$e->getMessage(), previous: $e);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        if (! $response->successful()) {
            throw new StudioFailed('Dosya yüklenemedi (HTTP '.$response->status().').');
        }

        return $readable;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function poll(string $path, array $body, string $resultKey, string $urlKey): ?string
    {
        $response = $this->post($path, $body, allowPending: true);

        if ($response->status() === 202) {
            return null;
        }

        $result = $response->json($resultKey);
        $url = is_array($result) ? ($result[$urlKey] ?? null) : null;

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function post(string $path, array $body, bool $allowPending = false): Response
    {
        try {
            $response = $this->http()->post($path, $body);
        } catch (ConnectionException $e) {
            throw new StudioFailed('RoEx\'e bağlanılamadı.', previous: $e);
        }

        if ($allowPending && $response->status() === 202) {
            return $response;
        }

        if (! $response->successful() || $response->json('error') === true) {
            throw new StudioFailed('RoEx hatası (HTTP '.$response->status().'): '.mb_substr((string) $response->json('message', ''), 0, 200));
        }

        return $response;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(self::API)
            ->withHeaders(['X-API-Key' => $this->apiKey])
            ->acceptJson()
            ->asJson()
            ->timeout(120);
    }

    private function taskId(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            throw new StudioFailed('RoEx görev kimliği dönmedi.');
        }

        return $value;
    }
}
