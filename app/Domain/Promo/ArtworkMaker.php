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

    public const TEMPLATES = ['gradient', 'minimal', 'sun', 'rings', 'type', 'split', 'photo'];

    /** Şablon küçük resimlerinde kullanılan paletler. */
    public const SAMPLE_PALETTES = [
        'gradient' => 'night', 'minimal' => 'sunset', 'sun' => 'ocean', 'rings' => 'pastel',
        'type' => 'neon', 'split' => 'sand', 'photo' => 'forest',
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
