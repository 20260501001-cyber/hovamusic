<?php

use App\Domain\Media\FfmpegLoudnessMeter;
use App\Models\MediaFile;

it('reads integrated loudness, range and true peak from the ebur128 summary', function () {
    $output = <<<'TXT'
[Parsed_ebur128_0 @ 0x1] t: 1.2  TARGET:-23 LUFS    M: -12.0 S:-120.7     I: -12.0 LUFS       LRA:   0.0 LU  FTPK: -3.1 dBFS  TPK: -3.1 dBFS
[Parsed_ebur128_0 @ 0x1] Summary:

  Integrated loudness:
    I:          -9.84 LUFS
    Threshold: -19.9 LUFS

  Loudness range:
    LRA:         5.23 LU
    Threshold:  -30.0 LUFS
    LRA low:    -14.1 LUFS
    LRA high:    -8.9 LUFS

  True peak:
    Peak:        0.27 dBFS
TXT;

    $result = FfmpegLoudnessMeter::parse($output);

    expect($result->integratedLufs)->toBe('-9.8')
        ->and($result->rangeLu)->toBe('5.2')
        ->and($result->truePeakDbtp)->toBe('0.3');
});

it('returns nothing for silence or unreadable output', function () {
    expect(FfmpegLoudnessMeter::parse("Summary:\n  I:   -inf LUFS\n"))->toBeNull()
        ->and(FfmpegLoudnessMeter::parse('error'))->toBeNull();
});

it('warns about clipping, hot peaks and extreme loudness', function (?string $lufs, ?string $peak, int $count) {
    $media = new MediaFile(['loudness_lufs' => $lufs, 'true_peak_dbtp' => $peak]);

    expect($media->loudnessNotes())->toHaveCount($count);
})->with([
    'balanced master' => ['-11.0', '-1.2', 0],
    'clipping and too loud' => ['-6.5', '0.4', 2],
    'hot peak' => ['-10.0', '-0.5', 1],
    'too quiet' => ['-22.0', '-3.0', 1],
    'not measured' => [null, null, 0],
]);
