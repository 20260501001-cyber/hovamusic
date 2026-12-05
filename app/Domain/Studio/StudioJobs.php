<?php

namespace App\Domain\Studio;

use App\Domain\Billing\BillingUnavailable;
use App\Domain\Billing\PolarClient;
use App\Domain\Media\ChunkedUploads;
use App\Enums\AudioJobKind;
use App\Enums\AudioJobStatus;
use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Jobs\AnalyzeAudioFile;
use App\Jobs\ProcessAudioJob;
use App\Models\AudioJob;
use App\Models\MediaFile;
use App\Models\Order;
use App\Models\Track;
use App\Models\User;
use App\Notifications\StudioJobFinished;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stüdyo işlerinin akışı. Temel mastering ücretsizdir ve doğrudan sonuç üretir.
 * Yapay zekâ işlerinde önce ücretsiz ön izleme hazırlanır; kullanıcı Polar ile
 * ödedikten sonra (webhook) son dosya alınır. Sonuç, kullanıcı isterse düzenlenebilir
 * yayındaki parçanın ses dosyası yapılır.
 */
class StudioJobs
{
    public const STYLES = ['POP', 'HIPHOP_GRIME', 'TRAP', 'ROCK_INDIE', 'ELECTRONIC', 'HOUSE', 'TECHNO', 'ACOUSTIC', 'JAZZ', 'LATIN', 'REGGAETON', 'AFROBEAT', 'K_POP', 'LO_FI', 'METAL', 'ORCHESTRAL', 'CINEMATIC', 'OTHER'];

    public const LOUDNESS = ['LOW', 'MEDIUM', 'HIGH'];

    public const BASIC_DAILY_LIMIT = 10;

    /** Ön izleme ve son dosya için en fazla deneme (10 saniye arayla). */
    public const MAX_POLLS = 120;

    public function __construct(
        private readonly AiAudioService $ai,
        private readonly BasicMasterer $basic,
        private readonly PolarClient $polar,
        private readonly Settings $settings,
    ) {}

    public function aiAvailable(AudioJobKind $kind): bool
    {
        $product = $kind->productSetting();

        return $this->ai->isAvailable() && $product !== null && trim((string) $this->settings->get($product)) !== '';
    }

    public function price(AudioJobKind $kind): ?string
    {
        $key = $kind->priceSetting();
        $value = $key !== null ? trim((string) $this->settings->get($key)) : '';

        return $value !== '' ? $value : null;
    }

    /**
     * @throws StudioFailed
     */
    public function master(User $user, Track $track, AudioJobKind $kind, ?string $style = null, ?string $loudness = null): AudioJob
    {
        $track->loadMissing(['audio', 'release']);

        if ($track->release?->user_id !== $user->id || $track->audio === null || $track->audio->validation_status !== MediaStatus::Valid) {
            throw new StudioFailed(__('studio.errors.track'));
        }

        if ($kind === AudioJobKind::MasterBasic && $this->basicCountToday($user) >= self::BASIC_DAILY_LIMIT) {
            throw new StudioFailed(__('studio.errors.daily_limit', ['count' => self::BASIC_DAILY_LIMIT]));
        }

        if ($kind === AudioJobKind::MasterAi && ! $this->aiAvailable($kind)) {
            throw new StudioFailed(__('studio.errors.unavailable'));
        }

        $job = new AudioJob([
            'track_id' => $track->id,
            'kind' => $kind,
            'status' => AudioJobStatus::Queued,
            'musical_style' => $kind === AudioJobKind::MasterAi ? $this->style($style) : null,
            'loudness' => $kind === AudioJobKind::MasterAi ? $this->loudness($loudness) : null,
            'input_media_id' => $track->audio->id,
        ]);
        $job->user()->associate($user);
        $job->save();

        ProcessAudioJob::dispatch($job)->afterCommit();

        return $job;
    }

    /**
     * @throws StudioFailed
     */
    public function createMix(User $user, ?string $style, ?string $loudness, ?Track $target = null): AudioJob
    {
        if (! $this->aiAvailable(AudioJobKind::MixAi)) {
            throw new StudioFailed(__('studio.errors.unavailable'));
        }

        if ($target !== null && $target->release?->user_id !== $user->id) {
            $target = null;
        }

        $job = new AudioJob([
            'track_id' => $target?->id,
            'kind' => AudioJobKind::MixAi,
            'status' => AudioJobStatus::Draft,
            'musical_style' => $this->style($style),
            'loudness' => $this->loudness($loudness),
        ]);
        $job->user()->associate($user);
        $job->save();

        return $job;
    }

    /**
     * @throws StudioFailed
     */
    public function startMix(AudioJob $job): AudioJob
    {
        $job->load('stems.media');
        $valid = $job->stems->filter(fn ($stem): bool => $stem->media?->validation_status === MediaStatus::Valid);

        if ($job->status !== AudioJobStatus::Draft || $valid->count() < 2 || $valid->count() !== $job->stems->count()) {
            throw new StudioFailed(__('studio.errors.stems'));
        }

        $job->forceFill(['status' => AudioJobStatus::Queued, 'error' => null])->save();
        ProcessAudioJob::dispatch($job)->afterCommit();

        return $job;
    }

    /**
     * Ön izlemesi hazır yapay zekâ işi için Polar ödeme sayfası.
     *
     * @throws StudioFailed
     */
    public function checkoutUrl(AudioJob $job, User $user): string
    {
        if ($job->status !== AudioJobStatus::PreviewReady || ! $job->kind->isPaid()) {
            throw new StudioFailed(__('studio.errors.not_payable'));
        }

        $product = trim((string) $this->settings->get((string) $job->kind->productSetting()));

        if ($product === '') {
            throw new StudioFailed(__('studio.errors.unavailable'));
        }

        try {
            $checkout = $this->polar->createProductCheckout($product, $user, route('panel.studio.show', $job).'?odeme=1', [
                'audio_job' => $job->ulid,
                'user' => $user->ulid,
            ]);
        } catch (BillingUnavailable $e) {
            throw new StudioFailed($e->getMessage(), previous: $e);
        }

        $job->forceFill(['polar_checkout_id' => $checkout['id']])->save();

        return $checkout['url'];
    }

    /**
     * Polar'dan ödenmiş sipariş geldiğinde (webhook). Aynı iş için ikinci ödeme
     * işi yeniden başlatmaz.
     */
    public function markPaid(string $jobUlid, ?Order $order): ?AudioJob
    {
        $job = AudioJob::query()->where('ulid', $jobUlid)->lockForUpdate()->first();

        if ($job === null || $job->paid_at !== null) {
            return $job;
        }

        // Sipariş başka bir kullanıcıya aitse (bozuk ya da kopyalanmış metadata) iş değişmez.
        if ($order?->user_id !== null && $order->user_id !== $job->user_id) {
            return null;
        }

        $job->forceFill([
            'status' => AudioJobStatus::Paid,
            'paid_at' => now(),
            'order_id' => $order?->id,
            'poll_attempts' => 0,
            'error' => null,
        ])->save();

        ProcessAudioJob::dispatch($job)->afterCommit();

        return $job;
    }

    /**
     * İşin bir adımını yürütür. Sonuç hazır değilse true döner (yeniden denenecek).
     */
    public function process(AudioJob $job): bool
    {
        $job->refresh();

        if (! $job->status->isWorking()) {
            return false;
        }

        try {
            $retry = match (true) {
                $job->kind === AudioJobKind::MasterBasic => $this->runBasic($job),
                $job->status === AudioJobStatus::Paid => $this->runFinal($job),
                default => $this->runPreview($job),
            };
        } catch (Throwable $e) {
            // Teknik ayrıntı yalnızca admin içindir; kullanıcı genel bir mesaj görür.
            $this->fail($job, $e->getMessage());
            report($e);

            return false;
        }

        if ($retry && $job->poll_attempts >= self::MAX_POLLS) {
            $this->fail($job, __('studio.errors.timeout'));

            return false;
        }

        if ($retry) {
            $job->forceFill(['poll_attempts' => $job->poll_attempts + 1])->save();
        }

        return $retry;
    }

    /**
     * Sonucu parçanın ses dosyası yapar. Önceki dosya, iş kaydı ona bağlı olduğu için silinmez.
     *
     * @throws StudioFailed
     */
    public function apply(AudioJob $job, Track $track): void
    {
        $track->loadMissing('release');
        $result = $job->result;

        if ($job->status !== AudioJobStatus::Done || $result === null || $result->validation_status !== MediaStatus::Valid || $track->release === null
            || $track->release->user_id !== $job->user_id || ! $track->release->isEditable()) {
            throw new StudioFailed(__('studio.errors.apply'));
        }

        DB::transaction(function () use ($job, $track, $result): void {
            $track->forceFill(['audio_file_id' => $result->id, 'duration_ms' => $result->duration_ms])->save();
            $job->forceFill(['applied_at' => now(), 'track_id' => $track->id])->save();
        });
    }

    private function runBasic(AudioJob $job): bool
    {
        $input = $job->input ?? throw new StudioFailed(__('studio.errors.track'));
        $job->forceFill(['status' => AudioJobStatus::Processing])->save();

        $temp = $this->tempPath();
        $this->basic->master($input->absolutePath(), $temp, (int) ($input->sample_rate ?: 44100));
        $media = $this->storeAudio($job, $temp, $this->resultName($job, $input->original_name));

        $job->forceFill(['status' => AudioJobStatus::Done, 'result_media_id' => $media->id, 'completed_at' => now()])->save();
        $this->notifyFinished($job);

        return false;
    }

    private function runPreview(AudioJob $job): bool
    {
        if ($job->status === AudioJobStatus::Queued) {
            $job->forceFill(['status' => AudioJobStatus::Processing])->save();
        }

        if ($job->provider_task_id === null) {
            $taskId = $job->kind->isMix()
                ? $this->ai->startMixPreview($this->stems($job), (string) $job->musical_style, (string) $job->loudness)
                : $this->ai->startMasterPreview(($job->input ?? throw new StudioFailed(__('studio.errors.track')))->absolutePath(), (string) $job->musical_style, (string) $job->loudness);

            $job->forceFill(['provider_task_id' => $taskId])->save();
        }

        $url = $job->kind->isMix() ? $this->ai->fetchMixPreview($job->provider_task_id) : $this->ai->fetchMasterPreview($job->provider_task_id);

        if ($url === null) {
            return true;
        }

        $temp = $this->tempPath();
        $this->ai->download($url, $temp);
        $media = $this->storeAudio($job, $temp, 'onizleme-'.$job->ulid.'.wav', analyze: false);

        $job->forceFill(['status' => AudioJobStatus::PreviewReady, 'preview_media_id' => $media->id, 'poll_attempts' => 0])->save();
        $this->notifyFinished($job);

        return false;
    }

    private function runFinal(AudioJob $job): bool
    {
        $url = $job->kind->isMix()
            ? $this->ai->fetchFinalMix((string) $job->provider_task_id, $this->stems($job), (string) $job->loudness)
            : $this->ai->fetchFinalMaster((string) $job->provider_task_id);

        if ($url === null) {
            return true;
        }

        $temp = $this->tempPath();
        $this->ai->download($url, $temp);
        $name = $job->kind->isMix() ? 'mix-'.$job->ulid.'.wav' : $this->resultName($job, $job->input?->original_name);
        $media = $this->storeAudio($job, $temp, $name);

        $job->forceFill(['status' => AudioJobStatus::Done, 'result_media_id' => $media->id, 'completed_at' => now()])->save();
        $this->notifyFinished($job);

        return false;
    }

    /**
     * @return list<array{path: string, group: string, presence: string}>
     */
    private function stems(AudioJob $job): array
    {
        return $job->stems()->with('media')->get()
            ->filter(fn ($stem): bool => $stem->media !== null)
            ->map(fn ($stem): array => ['path' => $stem->media->absolutePath(), 'group' => $stem->instrument_group, 'presence' => $stem->presence])
            ->values()
            ->all();
    }

    private function storeAudio(AudioJob $job, string $temp, string $name, bool $analyze = true): MediaFile
    {
        $user = $job->user;
        $ulid = Str::lower((string) Str::ulid());
        [$format, $mime] = self::sniff($temp);
        $path = "studio/{$user->ulid}/{$ulid}.{$format}";
        $name = preg_replace('/\.[a-z0-9]+$/i', '', $name).'.'.$format;
        $disk = Storage::disk(ChunkedUploads::DISK);

        $stream = fopen($temp, 'rb');
        $disk->writeStream($path, $stream);
        fclose($stream);
        $size = filesize($temp) ?: 0;
        @unlink($temp);

        $media = new MediaFile([
            'kind' => MediaKind::Audio,
            'disk' => ChunkedUploads::DISK,
            'path' => $path,
            'original_name' => Str::limit($name, 250, ''),
            'mime' => $mime,
            'size' => $size,
            'format' => $format,
            'validation_status' => $analyze ? MediaStatus::Pending : MediaStatus::Valid,
        ]);
        $media->ulid = $ulid;
        $media->user()->associate($user);
        $media->save();

        if ($analyze) {
            AnalyzeAudioFile::dispatch($media);
        }

        return $media;
    }

    /**
     * Dosyanın ilk baytlarına göre biçim: sağlayıcı ön izlemeyi MP3 verebilir.
     *
     * @return array{0: string, 1: string}
     */
    private static function sniff(string $path): array
    {
        $handle = fopen($path, 'rb');
        $header = (string) fread($handle, 12);
        fclose($handle);

        return match (true) {
            str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WAVE' => ['wav', 'audio/wav'],
            str_starts_with($header, 'fLaC') => ['flac', 'audio/flac'],
            str_starts_with($header, 'ID3') || (strlen($header) > 1 && ord($header[0]) === 0xFF && (ord($header[1]) & 0xE0) === 0xE0) => ['mp3', 'audio/mpeg'],
            default => ['wav', 'audio/wav'],
        };
    }

    private function fail(AudioJob $job, string $message): void
    {
        $job->forceFill(['status' => AudioJobStatus::Failed, 'error' => mb_substr($message, 0, 500)])->save();
        $this->notifyFinished($job);
    }

    private function notifyFinished(AudioJob $job): void
    {
        $job->user?->notify(new StudioJobFinished($job));
    }

    private function basicCountToday(User $user): int
    {
        return AudioJob::query()
            ->where('user_id', $user->id)
            ->where('kind', AudioJobKind::MasterBasic)
            ->where('created_at', '>=', now()->subDay())
            ->count();
    }

    private function resultName(AudioJob $job, ?string $original): string
    {
        $base = pathinfo((string) $original, PATHINFO_FILENAME) ?: 'parca';

        return $base.'-master.wav';
    }

    private function style(?string $style): string
    {
        return in_array($style, self::STYLES, true) ? $style : 'POP';
    }

    private function loudness(?string $loudness): string
    {
        return in_array($loudness, self::LOUDNESS, true) ? $loudness : 'MEDIUM';
    }

    private function tempPath(): string
    {
        $dir = storage_path('app/studio-tmp');

        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        return $dir.'/'.Str::lower((string) Str::ulid()).'.wav';
    }
}
