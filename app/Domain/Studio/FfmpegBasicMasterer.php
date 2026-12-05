<?php

namespace App\Domain\Studio;

use Illuminate\Support\Facades\Process;

/**
 * Ücretsiz temel mastering (yapay zekâ değil): çok düşük frekansları temizler, hafif
 * sıkıştırma uygular ve iki geçişli loudnorm ile sesi -14 LUFS'a, gerçek tepeyi
 * -1 dBTP'ye getirir. Sonuç, kaynağın örnekleme hızında 24 bit WAV'dır.
 */
class FfmpegBasicMasterer implements BasicMasterer
{
    public const TARGET_LUFS = '-14';

    public const TARGET_TRUE_PEAK = '-1.0';

    private const CHAIN = 'highpass=f=25,acompressor=threshold=-18dB:ratio=2:attack=20:release=250';

    public function __construct(private readonly string $binary = 'ffmpeg') {}

    public function master(string $inputPath, string $outputPath, int $sampleRate): void
    {
        $loudnorm = 'loudnorm=I='.self::TARGET_LUFS.':TP='.self::TARGET_TRUE_PEAK.':LRA=11';

        $first = Process::timeout(900)->run([
            $this->binary, '-hide_banner', '-nostats', '-i', $inputPath, '-af', self::CHAIN.','.$loudnorm.':print_format=json', '-f', 'null', '-',
        ]);

        $measured = $first->successful() ? self::measured($first->errorOutput()) : null;

        if ($measured === null) {
            throw new StudioFailed('Ses ölçülemedi.');
        }

        $filter = self::CHAIN.','.$loudnorm
            .':measured_I='.$measured['input_i']
            .':measured_TP='.$measured['input_tp']
            .':measured_LRA='.$measured['input_lra']
            .':measured_thresh='.$measured['input_thresh']
            .':offset='.$measured['target_offset']
            .':linear=true,aresample='.max(44100, $sampleRate);

        $second = Process::timeout(900)->run([
            $this->binary, '-hide_banner', '-nostats', '-y', '-i', $inputPath, '-af', $filter, '-c:a', 'pcm_s24le', $outputPath,
        ]);

        if ($second->failed() || ! is_file($outputPath) || filesize($outputPath) === 0) {
            throw new StudioFailed('Mastering tamamlanamadı.');
        }
    }

    /**
     * loudnorm'un ilk geçişte yazdığı JSON ölçümü.
     *
     * @return array{input_i: string, input_tp: string, input_lra: string, input_thresh: string, target_offset: string}|null
     */
    public static function measured(string $output): ?array
    {
        $start = strrpos($output, '{');
        $end = strrpos($output, '}');

        if ($start === false || $end === false || $end < $start) {
            return null;
        }

        $data = json_decode(substr($output, $start, $end - $start + 1), true);
        $keys = ['input_i', 'input_tp', 'input_lra', 'input_thresh', 'target_offset'];

        if (! is_array($data)) {
            return null;
        }

        $values = [];

        foreach ($keys as $key) {
            $value = (string) ($data[$key] ?? '');

            if (! is_numeric($value)) {
                return null;
            }

            $values[$key] = $value;
        }

        return $values;
    }
}
