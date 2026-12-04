<?php

namespace App\Console\Commands;

use App\Domain\Instagram\InstagramFeed;
use App\Domain\Instagram\InstagramSync;
use App\Domain\Instagram\InstagramTokenStore;
use App\Domain\Instagram\InstagramUnavailable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncInstagramPosts extends Command
{
    protected $signature = 'hova:instagram-sync';

    protected $description = 'Instagram hesabının son gönderilerini ana sayfa için çeker; erişim token\'ını gerektiğinde yeniler.';

    public function handle(InstagramFeed $feed, InstagramSync $sync, InstagramTokenStore $tokens): int
    {
        if (! $feed->isAvailable()) {
            $this->components->warn('Instagram bağlantısı yapılandırılmadı; gönderi eşitleme atlandı.');

            return self::SUCCESS;
        }

        if ($tokens->refreshDue()) {
            try {
                $feed->refreshToken();
                $this->components->info('Instagram token\'ı yenilendi.');
            } catch (InstagramUnavailable $e) {
                // Yenileme başarısızsa mevcut token süresi dolana kadar çalışmaya devam eder.
                Log::warning('Instagram token yenilenemedi.', ['error' => $e->getMessage()]);
            }
        }

        try {
            $result = $sync->run();
        } catch (InstagramUnavailable $e) {
            Log::warning('Instagram gönderileri alınamadı.', ['error' => $e->getMessage()]);
            $this->components->error('Instagram gönderileri alınamadı: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Yeni: {$result['added']}, güncellenen: {$result['updated']}, kaldırılan: {$result['removed']}, görsel hatası: {$result['failed']}");

        return self::SUCCESS;
    }
}
