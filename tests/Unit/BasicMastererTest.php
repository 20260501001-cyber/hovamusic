<?php

use App\Domain\Studio\FfmpegBasicMasterer;

it('reads the loudnorm measurement from ffmpeg output', function () {
    $output = <<<'TXT'
    size=N/A time=00:00:05.00 bitrate=N/A speed=10x
    [Parsed_loudnorm_2 @ 0x1] 
    {
    	"input_i" : "-21.85",
    	"input_tp" : "-20.52",
    	"input_lra" : "0.00",
    	"input_thresh" : "-31.85",
    	"output_i" : "-13.95",
    	"target_offset" : "-0.05"
    }
    TXT;

    expect(FfmpegBasicMasterer::measured($output))->toBe([
        'input_i' => '-21.85',
        'input_tp' => '-20.52',
        'input_lra' => '0.00',
        'input_thresh' => '-31.85',
        'target_offset' => '-0.05',
    ]);
});

it('rejects silent or unreadable measurements', function () {
    expect(FfmpegBasicMasterer::measured('{"input_i" : "-inf", "input_tp" : "-inf", "input_lra" : "0", "input_thresh" : "-70", "target_offset" : "0"}'))->toBeNull()
        ->and(FfmpegBasicMasterer::measured('hata'))->toBeNull();
});
