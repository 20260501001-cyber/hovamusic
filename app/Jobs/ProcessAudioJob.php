<?php

namespace App\Jobs;

use App\Domain\Studio\StudioJobs;
use App\Models\AudioJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Stüdyo işinin bir adımı. Sağlayıcının sonucu hazır değilse iş 10 saniye sonra
 * yeniden kuyruğa girer; deneme sınırı StudioJobs'ta tutulur.
 */
class ProcessAudioJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public AudioJob $audioJob)
    {
        $this->onQueue('media');
    }

    public function handle(StudioJobs $studio): void
    {
        if ($studio->process($this->audioJob)) {
            self::dispatch($this->audioJob)->delay(now()->addSeconds(10));
        }
    }
}
