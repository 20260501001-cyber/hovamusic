<?php

namespace App\Domain\Media;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * ffmpeg'in ebur128 filtresiyle ses yüksekliği ölçümü. Özet, standart hata
 * çıktısının sonundaki "Summary" bölümünden okunur.
 */
class FfmpegLoudnessMeter implements LoudnessMeter
{
    public function __construct(private readonly string $binary = 'ffmpeg') {}

    public function measure(string $absolutePath): ?LoudnessResult
    {
        $result = Process::timeout(600)->run([
            $this->binary, '-nostats', '-hide_banner', '-i', $absolutePath, '-filter_complex', 'ebur128=peak=true', '-f', 'null', '-',
        ]);

        if ($result->failed()) {
            Log::warning('ffmpeg ses yüksekliğini ölçemedi.', ['error' => mb_substr($result->errorOutput(), -500)]);

            return null;
        }

        return self::parse($result->errorOutput());
    }

    public static function parse(string $output): ?LoudnessResult
    {
        $position = strrpos($output, 'Summary:');

        if ($position === false) {
            return null;
        }

        $summary = substr($output, $position);
        $number = '(-?(?:\d+(?:\.\d+)?|inf))';

        if (! preg_match('/I:\s+'.$number.'\s+LUFS/', $summary, $integrated) || $integrated[1] === '-inf') {
            return null;
        }

        $range = preg_match('/LRA:\s+'.$number.'\s+LU/', $summary, $m) ? $m[1] : null;
        $peak = preg_match('/Peak:\s+'.$number.'\s+dBFS/', $summary, $m) ? $m[1] : null;

        return new LoudnessResult(
            self::oneDecimal($integrated[1]),
            $range !== null ? self::oneDecimal($range) : null,
            $peak !== null && $peak !== '-inf' ? self::oneDecimal($peak) : null,
        );
    }

    private static function oneDecimal(string $value): string
    {
        return number_format(round((float) $value, 1), 1, '.', '');
    }
}
