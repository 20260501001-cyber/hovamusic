<?php

namespace App\Domain\Promo;

use App\Support\Images\Graphic;

/**
 * Sanatçı ve yayın adından kare kapak üretir. Şablonlar 1000 birimlik kareye göre
 * çizilir ve istenen boyuta ölçeklenir (önizleme küçük, indirme 3000 px).
 * Paletlerdeki renkler kapağın içeriğidir; arayüz renkleri değildir.
 */
class ArtworkMaker
{
    public const SIZE = 3000;

    public const TEMPLATES = ['gradient', 'minimal', 'sun', 'rings', 'type', 'split', 'photo', 'skull', 'skull_smoke', 'cigarette', 'grunge', 'flames'];

    /** Şablon küçük resimlerinde kullanılan paletler. */
    public const SAMPLE_PALETTES = [
        'gradient' => 'night', 'minimal' => 'sunset', 'sun' => 'ocean', 'rings' => 'pastel',
        'type' => 'neon', 'split' => 'sand', 'photo' => 'forest',
        'skull' => 'mono', 'skull_smoke' => 'night', 'cigarette' => 'mono', 'grunge' => 'sand', 'flames' => 'mono',
    ];

    /** @var array<string, array{bg: array{int, int, int}, bg2: array{int, int, int}, ink: array{int, int, int}, accent: array{int, int, int}}> */
    public const PALETTES = [
        'night' => ['bg' => [11, 11, 14], 'bg2' => [52, 38, 190], 'ink' => [242, 241, 239], 'accent' => [156, 148, 255]],
        'sunset' => ['bg' => [255, 94, 58], 'bg2' => [255, 186, 73], 'ink' => [255, 248, 235], 'accent' => [118, 22, 62]],
        'ocean' => ['bg' => [8, 36, 82], 'bg2' => [32, 160, 214], 'ink' => [236, 248, 255], 'accent' => [150, 236, 255]],
        'forest' => ['bg' => [14, 44, 33], 'bg2' => [106, 156, 82], 'ink' => [240, 245, 228], 'accent' => [214, 232, 126]],
        'pastel' => ['bg' => [250, 216, 228], 'bg2' => [196, 216, 255], 'ink' => [58, 38, 82], 'accent' => [255, 128, 164]],
        'mono' => ['bg' => [18, 18, 18], 'bg2' => [96, 96, 96], 'ink' => [246, 246, 246], 'accent' => [196, 196, 196]],
        'neon' => ['bg' => [12, 0, 32], 'bg2' => [210, 0, 150], 'ink' => [240, 255, 250], 'accent' => [0, 250, 200]],
        'sand' => ['bg' => [236, 224, 204], 'bg2' => [196, 160, 120], 'ink' => [40, 30, 24], 'accent' => [180, 72, 40]],
    ];

    private float $u = 1.0;

    public function render(string $title, string $artist, string $template, string $palette, ?string $photoPath = null, int $size = self::SIZE): string
    {
        $p = self::PALETTES[$palette] ?? self::PALETTES['night'];
        $this->u = $size / 1000;
        $g = new Graphic($size, $size, $p['bg']);

        match ($template) {
            'minimal' => $this->minimal($g, $p, $title, $artist),
            'sun' => $this->sun($g, $p, $title, $artist),
            'rings' => $this->rings($g, $p, $title, $artist),
            'type' => $this->type($g, $p, $title, $artist),
            'split' => $this->split($g, $p, $title, $artist),
            'photo' => $this->photo($g, $p, $title, $artist, $photoPath),
            'skull' => $this->skull($g, $p, $title, $artist),
            'skull_smoke' => $this->skullSmoke($g, $p, $title, $artist),
            'cigarette' => $this->cigarette($g, $p, $title, $artist),
            'grunge' => $this->grunge($g, $p, $title, $artist),
            'flames' => $this->flames($g, $p, $title, $artist),
            default => $this->gradient($g, $p, $title, $artist),
        };

        return $g->jpeg(92);
    }

    /**
     * @param  array<string, array{int, int, int}>  $p
     */
    private function gradient(Graphic $g, array $p, string $title, string $artist): void
    {
        $g->gradient($p['bg'], $p['bg2'], diagonal: true);
        $g->circle($this->x(820), $this->x(200), $this->x(520), $p['accent'], 0.18);
        $g->circle($this->x(120), $this->x(900), $this->x(380), $p['ink'], 0.06);

        $g->text($artist, $this->x(70), $this->x(110), $this->pt(30), 'bold', $p['ink'], opacity: 0.9);
        [$size, $lines] = $g->fit($title, 'bold', $this->x(860), $this->pt(120), $this->pt(44), 3);
        $height = (count($lines) - 1) * Graphic::lineHeight($size, 1.0);
        $g->lines($lines, $this->x(70), (int) round($this->x(920) - $height), $size, 'bold', $p['ink'], leading: 1.0);
    }

    /**
     * @param  array<string, array{int, int, int}>  $p
     */
    private function minimal(Graphic $g, array $p, string $title, string $artist): void
    {
        $inset = $this->x(60);
        $line = max(2, $this->x(4));
        $g->rect($inset, $inset, $g->width - $inset, $inset + $line, $p['ink'], 0.8);
        $g->rect($inset, $g->height - $inset - $line, $g->width - $inset, $g->height - $inset, $p['ink'], 0.8);
        $g->rect($inset, $inset, $inset + $line, $g->height - $inset, $p['ink'], 0.8);
        $g->rect($g->width - $inset - $line, $inset, $g->width - $inset, $g->height - $inset, $p['ink'], 0.8);

        [$size, $lines] = $g->fit($title, 'expanded', $this->x(760), $this->pt(84), $this->pt(34), 3);
        $height = (count($lines) - 1) * Graphic::lineHeight($size, 1.1);
        $baseline = (int) round($this->x(500) - $height / 2);
        $last = $g->lines($lines, $this->x(500), $baseline, $size, 'expanded', $p['ink'], 'center', 1.1);
        $g->rect($this->x(460), $last + $this->x(50), $this->x(540), $last + $this->x(50) + $line, $p['accent']);
        [$artistSize, $artistLines] = $g->fit($artist, 'regular', $this->x(700), $this->pt(28), $this->pt(16), 1);
        $g->text($artistLines[0], $this->x(500), $last + $this->x(120), $artistSize, 'regular', $p['ink'], 'center', 0.85);
    }

    /**
     * @param  array<string, array{int, int, int}>  $p
     */
    private function sun(Graphic $g, array $p, string $title, string $artist): void
    {
        $g->gradient($p['bg'], $p['bg2']);
        $cx = $this->x(500);
        $cy = $this->x(470);
        $g->circle($cx, $cy, $this->x(560), $p['accent']);

        for ($i = 0; $i < 6; $i++) {
            $y = $this->x(500 + $i * 42);
            $band = $this->x(6 + $i * 5);
            $g->rect(0, $y, $g->width, $y + $band, Graphic::mix($p['bg'], $p['bg2'], ($y / $g->height)));
        }

        $g->rect(0, $this->x(760), $g->width, $g->height, $p['bg'], 0.55);
        [$size, $lines] = $g->fit($title, 'condensed', $this->x(880), $this->pt(110), $this->pt(40), 2);
        $height = (count($lines) - 1) * Graphic::lineHeight($size, 0.95);
        $g->lines($lines, $cx, (int) round($this->x(905) - $height), $size, 'condensed', $p['ink'], 'center', 0.95);
        $g->text($artist, $cx, $this->x(110), $this->pt(28), 'bold', $p['ink'], 'center');
    }

    /**
     * @param  array<string, array{int, int, int}>  $p
     */
    private function rings(Graphic $g, array $p, string $title, string $artist): void
    {
        $g->gradient($p['bg'], Graphic::mix($p['bg'], $p['bg2'], 0.45), diagonal: true);

        $base = Graphic::mix($p['bg'], $p['bg2'], 0.3);

        for ($i = 9; $i >= 0; $i--) {
            $diameter = $this->x(220 + $i * 190);
            $g->circle($this->x(1000), $this->x(0), $diameter, $p['accent'], 0.85 - $i * 0.075);
            $g->circle($this->x(1000), $this->x(0), $diameter - $this->x(34), $base, 0.92);
        }

        $g->circle($this->x(1000), $this->x(0), $this->x(200), $p['accent']);
        [$size, $lines] = $g->fit($title, 'bold', $this->x(760), $this->pt(100), $this->pt(40), 3);
        $height = (count($lines) - 1) * Graphic::lineHeight($size, 1.0);
        $last = $g->lines($lines, $this->x(70), (int) round($this->x(820) - $height), $size, 'bold', $p['ink'], leading: 1.0);
        $g->text($artist, $this->x(74), $last + $this->x(80), $this->pt(30), 'regular', $p['ink'], opacity: 0.9);
    }

    /**
     * @param  array<string, array{int, int, int}>  $p
     */
    private function type(Graphic $g, array $p, string $title, string $artist): void
    {
        $g->rect(0, 0, $g->width, $g->height, $p['bg']);
        [$size, $lines] = $g->fit($title, 'condensed', $this->x(920), $this->pt(150), $this->pt(60), 1);
        $line = $lines[0];
        $step = Graphic::lineHeight($size, 0.92);
        $rows = max(1, (int) floor(($this->x(870) - $this->x(80)) / $step));
        $top = (int) round($this->x(80) + ($this->x(790) - $rows * $step) / 2 + $step * 0.78);

        for ($i = 0; $i < $rows; $i++) {
            $highlight = $i === intdiv($rows, 2);
            $g->text($line, $this->x(40), (int) round($top + $i * $step), $size, 'condensed', $highlight ? $p['accent'] : $p['ink'], opacity: $highlight ? 1.0 : 0.16 + 0.05 * ($i % 3));
        }

        $g->rect(0, $this->x(900), $g->width, $g->height, $p['accent']);
        [$artistSize, $artistLines] = $g->fit($artist, 'bold', $this->x(900), $this->pt(34), $this->pt(18), 1);
        $g->text($artistLines[0], $this->x(40), $this->x(966), $artistSize, 'bold', $p['bg']);
    }

    /**
     * @param  array<string, array{int, int, int}>  $p
     */
    private function split(Graphic $g, array $p, string $title, string $artist): void
    {
        $g->rect(0, 0, $g->width, $this->x(620), $p['bg2']);
        $g->circle($this->x(500), $this->x(620), $this->x(420), $p['accent']);
        $g->rect(0, $this->x(620), $g->width, $g->height, $p['bg']);
        imagefilledarc($g->image, $this->x(500), $this->x(620), $this->x(420), $this->x(420), 0, 180, $g->color(Graphic::mix($p['accent'], $p['bg'], 0.55)), IMG_ARC_PIE);

        [$size, $lines] = $g->fit($title, 'bold', $this->x(860), $this->pt(76), $this->pt(32), 2);
        $g->lines($lines, $this->x(500), $this->x(905) - (int) round((count($lines) - 1) * Graphic::lineHeight($size)), $size, 'bold', $p['ink'], 'center');
        $g->text($artist, $this->x(500), $this->x(110), $this->pt(30), 'bold', $p['ink'], 'center');
    }

    /**
     * @param  array<string, array{int, int, int}>  $p
     */
    private function photo(Graphic $g, array $p, string $title, string $artist, ?string $photoPath): void
    {
        if ($photoPath === null || ! $g->placeCover($photoPath, 0, 0, $g->width)) {
            $g->gradient($p['bg'], $p['bg2'], diagonal: true);
        }

        $g->fade($this->x(520), $g->height, [0, 0, 0], 0.78);
        [$size, $lines] = $g->fit($title, 'bold', $this->x(860), $this->pt(96), $this->pt(40), 2);
        $height = (count($lines) - 1) * Graphic::lineHeight($size, 1.0);
        $last = $g->lines($lines, $this->x(70), (int) round($this->x(850) - $height), $size, 'bold', [255, 255, 255], leading: 1.0);
        [$artistSize, $artistLines] = $g->fit($artist, 'regular', $this->x(860), $this->pt(32), $this->pt(18), 1);
        $g->text($artistLines[0], $this->x(72), $last + $this->x(76), $artistSize, 'regular', [255, 255, 255], opacity: 0.9);
    }

    /**
     * Koyu zemin: paletin zemin rengi siyaha yaklaştırılır, kir ve kenar gölgesi eklenir.
     *
     * @param  array<string, array{int, int, int}>  $p
     */
    private function darkGround(Graphic $g, array $p, float $depth = 0.65): void
    {
        $base = Graphic::mix($p['bg'], [0, 0, 0], $depth);
        $g->gradient(Graphic::mix($base, $p['bg2'], 0.12), $base);
        $g->cover('grime');
        $g->vignette(0.75);
    }

    /**
     * Kurukafa: tek renk baskı kurukafa, harf aralıklı sanatçı, gotik başlık.
     *
     * @param  array<string, array{int, int, int}>  $p
     */
    private function skull(Graphic $g, array $p, string $title, string $artist): void
    {
        $this->darkGround($g, $p);
        $g->cracks(crc32($title), 4, $p['ink'], 0.28, $this->u);
        $g->glow($this->x(500), $this->x(470), $this->x(820), $p['accent'], 0.22);
        $g->layer('skull', $this->x(180), $this->x(140), $this->x(640), $this->x(640), $p['ink']);

        [$artistSize, $artistLines] = $g->fit($artist, 'serif', $this->x(620), $this->pt(26), $this->pt(15), 1);
        $g->tracked($artistLines[0], $this->x(500), $this->x(105), $artistSize, 'serif', $p['ink'], 'center', 0.55, 0.9);

        $font = Graphic::fontFor($title, 'gothic');
        [$size, $lines] = $g->fit($title, $font, $this->x(880), $this->pt(118), $this->pt(44), 2);
        $height = (count($lines) - 1) * Graphic::lineHeight($size, 0.95);
        $g->lines($lines, $this->x(500), (int) round($this->x(920) - $height), $size, $font, $p['ink'], 'center', 0.95);
        $g->cover('dust');
    }

    /**
     * Sigaralı kurukafa: ağzında yanan sigara, yükselen duman.
     *
     * @param  array<string, array{int, int, int}>  $p
     */
    private function skullSmoke(Graphic $g, array $p, string $title, string $artist): void
    {
        $this->darkGround($g, $p, 0.55);
        $g->glow($this->x(480), $this->x(600), $this->x(900), $p['accent'], 0.3);

        $box = ['x' => 150, 'y' => 250, 'size' => 620];
        $g->layer('skull', $this->x($box['x']), $this->x($box['y']), $this->x($box['size']), $this->x($box['size']), $p['ink']);

        $ember = $this->lit($g, $box['x'] + $box['size'] * 0.6, $box['y'] + $box['size'] * 0.745, 430, 14.0);
        $g->layer('smoke', $this->x($ember[0] - 190), $this->x($ember[1] - 600), $this->x(380), $this->x(608));

        [$size, $lines] = $g->fit($title, 'serif_black', $this->x(880), $this->pt(96), $this->pt(40), 2);
        $g->lines($lines, $this->x(500), $this->x(150), $size, 'serif_black', $p['ink'], 'center', 0.95);
        [$artistSize, $artistLines] = $g->fit($artist, 'serif', $this->x(700), $this->pt(26), $this->pt(15), 1);
        $g->tracked($artistLines[0], $this->x(500), $this->x(955), $artistSize, 'serif', $p['ink'], 'center', 0.55, 0.9);
        $g->cover('dust');
    }

    /**
     * Duman: çaprazda yanan sigara, bütün kapağa yayılan duman, aralıklı başlık.
     *
     * @param  array<string, array{int, int, int}>  $p
     */
    private function cigarette(Graphic $g, array $p, string $title, string $artist): void
    {
        $this->darkGround($g, $p, 0.7);
        $ember = $this->lit($g, 140, 690, 640, 24.0);
        $g->layer('smoke', $this->x($ember[0] - 290), $this->x($ember[1] - 930), $this->x(580), $this->x(928));

        $upper = mb_strtoupper($title);
        $tracking = 0.6;
        $size = $this->pt(70);

        while ($size > $this->pt(26) && $g->trackedWidth($upper, $size, 'serif', $tracking) > $this->x(880)) {
            $size *= 0.94;
        }

        if ($g->trackedWidth($upper, $size, 'serif', $tracking) > $this->x(880)) {
            [$size, $lines] = $g->fit($upper, 'serif', $this->x(880), $size, $this->pt(22), 2);
            $g->lines($lines, $this->x(500), $this->x(845), $size, 'serif', $p['ink'], 'center');
        } else {
            $g->tracked($upper, $this->x(500), $this->x(880), $size, 'serif', $p['ink'], 'center', $tracking);
        }

        $g->text($artist, $this->x(500), $this->x(950), $this->pt(22), 'serif', $p['ink'], 'center', 0.85);
        $g->cover('dust');
    }

    /**
     * Grunge: kirli zemin, eğik bant üzerinde başlık, çatlaklar.
     *
     * @param  array<string, array{int, int, int}>  $p
     */
    private function grunge(Graphic $g, array $p, string $title, string $artist): void
    {
        $g->gradient(Graphic::mix($p['bg'], [0, 0, 0], 0.2), Graphic::mix($p['bg2'], [0, 0, 0], 0.45), diagonal: true);
        $g->cover('grime');
        $g->cover('grime');
        $g->cracks(crc32($artist.$title), 6, [0, 0, 0], 0.45, $this->u * 1.2);

        $upper = mb_strtoupper($title);
        [$size, $lines] = $g->fit($upper, 'condensed', $this->x(760), $this->pt(150), $this->pt(50), 2);
        $lineHeight = Graphic::lineHeight($size, 0.92);
        $top = $this->x(560) - (int) round((count($lines) - 1) * $lineHeight / 2);

        $angle = 4.0;
        $radians = deg2rad($angle);
        $cap = $size * 1.333 * 0.72;

        foreach ($lines as $i => $line) {
            $cy = (int) round($top + $i * $lineHeight - $cap / 2);
            $width = $g->textWidth($line, $size, 'condensed');
            $this->tape($g, $this->x(500), $cy, $width + $this->x(60), (int) round($cap * 1.45), $angle, $p['ink']);
            [$dx, $dy] = [-$width / 2, $cap / 2];
            $g->angledText($line, (int) round($this->x(500) + $dx * cos($radians) + $dy * sin($radians)), (int) round($cy - $dx * sin($radians) + $dy * cos($radians)), $size, 'condensed', $p['bg'], $angle);
        }

        [$artistSize, $artistLines] = $g->fit($artist, 'bold', $this->x(600), $this->pt(34), $this->pt(18), 1);
        $artistWidth = $g->textWidth($artistLines[0], $artistSize, 'bold');
        $this->tape($g, $this->x(90) + intdiv($artistWidth, 2), $this->x(180), $artistWidth + $this->x(50), $this->x(72), -2.0, $p['accent']);
        $g->text($artistLines[0], $this->x(90), $this->x(180) + (int) round($artistSize * 1.333 * 0.36), $artistSize, 'bold', $p['bg']);
        $g->cover('dust');
        $g->vignette(0.55);
    }

    /**
     * Alev: alttan yükselen ateş, gotik başlık.
     *
     * @param  array<string, array{int, int, int}>  $p
     */
    private function flames(Graphic $g, array $p, string $title, string $artist): void
    {
        $this->darkGround($g, $p, 0.8);
        $g->glow($this->x(500), $this->x(1000), $this->x(1400), [220, 70, 10], 0.35);
        $g->layer('flames', $this->x(-40), $this->x(520), $this->x(1080), $this->x(500));

        $g->tracked(mb_strtoupper($artist), $this->x(500), $this->x(110), $this->pt(24), 'serif', $p['ink'], 'center', 0.6, 0.9);
        $font = Graphic::fontFor($title, 'gothic');
        [$size, $lines] = $g->fit($title, $font, $this->x(880), $this->pt(140), $this->pt(50), 2);
        $height = (count($lines) - 1) * Graphic::lineHeight($size, 0.95);
        $g->lines($lines, $this->x(500), (int) round($this->x(470) - $height / 2), $size, $font, $p['ink'], 'center', 0.95);
        $g->cover('dust');
    }

    /**
     * Filtre ucu ($x, $y) noktasında, $angle derece eğik yanan sigara; korun konumunu döndürür.
     *
     * @return array{float, float}
     */
    private function lit(Graphic $g, float $x, float $y, float $length, float $angle): array
    {
        $radians = deg2rad($angle);
        $tip = (0.03 - 0.5) * $length;
        $center = [$x - $tip * cos($radians), $y + $tip * sin($radians)];
        $emberOffset = (0.9 - 0.5) * $length;
        $ember = [$center[0] + $emberOffset * cos($radians), $center[1] - $emberOffset * sin($radians)];
        $height = $length * 144 / 1200;

        $g->layer('cigarette', $this->x($center[0] - $length / 2), $this->x($center[1] - $height / 2), $this->x($length), $this->x($height), angle: $angle);
        $g->glow($this->x($ember[0]), $this->x($ember[1]), $this->x($length * 0.22), [255, 120, 30], 0.55);

        return $ember;
    }

    /**
     * Döndürülmüş bant (dikdörtgen), merkez ($cx, $cy).
     *
     * @param  array{int, int, int}  $rgb
     */
    private function tape(Graphic $g, int $cx, int $cy, int $width, int $height, float $angle, array $rgb): void
    {
        $radians = deg2rad($angle);
        $points = [];

        foreach ([[-1, -1], [1, -1], [1, 1], [-1, 1]] as [$sx, $sy]) {
            $dx = $sx * $width / 2 + ($sx * $sy > 0 ? 6 : -6) * $this->u;
            $dy = $sy * $height / 2;
            $points[] = [(int) round($cx + $dx * cos($radians) + $dy * sin($radians)), (int) round($cy - $dx * sin($radians) + $dy * cos($radians))];
        }

        $g->polygon($points, $rgb, 0.95);
    }

    private function x(float $units): int
    {
        return (int) round($units * $this->u);
    }

    /**
     * 1000 birimlik karedeki piksel yüksekliğini puntoya çevirir.
     */
    private function pt(float $units): float
    {
        return $units * $this->u / 1.333;
    }
}
