<?php

namespace App\Domain\Promo;

use App\Support\Images\Graphic;
use GdImage;

/**
 * Instagram için "OUT NOW" paylaşım görseli: siyah zemin, ortada hafif döndürülmüş
 * yuvarlak köşeli kapak, sol üstte şirket adı, sağ üstte logo, altta yayın adı,
 * sanatçı ve mağaza adları.
 */
class ReleasePost
{
    public const FORMATS = [
        'square' => [1080, 1080],
        'portrait' => [1080, 1350],
        'story' => [1080, 1920],
    ];

    public const STORES = 'Spotify  ·  Apple Music  ·  YouTube  ·  TIDAL  ·  Deezer';

    private const BG = [0, 0, 0];

    private const INK = [242, 241, 239];

    private const MUTED = [160, 158, 168];

    /** Logo dosyasında "H" harfinin kutusu (512 px kare görsel). */
    private const LOGO_GLYPH = [172, 169, 158, 173];

    public function render(?string $coverPath, string $title, string $artist, string $format = 'square', string $company = 'Hova Network Ltd.'): string
    {
        [$width, $height] = self::FORMATS[$format] ?? self::FORMATS['square'];
        $u = $width / 1080;
        $g = new Graphic($width, $height, self::BG);
        $cover = $coverPath !== null ? Graphic::squareFromFile($coverPath, 1200) : null;
        $story = $format === 'story';

        if ($cover !== null) {
            $this->glow($g, $cover);
        }

        $margin = (int) round(72 * $u);
        $g->text($company, $margin, (int) round(86 * $u), 22 * $u, 'bold', self::INK);
        $this->logo($g, $width - $margin, (int) round(34 * $u), (int) round(62 * $u));
        $g->text('hovamusic.com', $width - $margin + (int) round(8 * $u), (int) round(128 * $u), 13.5 * $u, 'regular', self::INK, 'right');

        $cardSize = (int) round(($story ? 800 : ($format === 'portrait' ? 720 : 640)) * $u);
        $cardY = (int) round($story ? $height * 0.42 : ($format === 'portrait' ? $height * 0.45 : $height * 0.47));
        $g->placeCard($cover ?? $this->placeholder(), intdiv($width, 2), $cardY, $cardSize, (int) round($cardSize * 0.045), 5.0);

        if ($story) {
            $this->storyFooter($g, $title, $artist, $u);
        } else {
            $this->footer($g, $title, $artist, $u, $margin);
        }

        return $g->png();
    }

    private function footer(Graphic $g, string $title, string $artist, float $u, int $margin): void
    {
        $bottom = $g->height - (int) round(26 * $u);
        $right = $g->width - (int) round(24 * $u);

        $g->text('OUT NOW', $right, $bottom - (int) round(62 * $u), 66 * $u, 'bold', self::INK, 'right');
        $g->text(self::STORES, $right, $bottom, 12.5 * $u, 'bold', self::INK, 'right', 0.92);

        $left = (int) round(52 * $u);
        $titleWidth = (int) round($g->width - $left - $g->textWidth('OUT NOW', 66 * $u, 'bold') - 70 * $u);
        [$size, $lines] = $g->fit($title, 'bold', max(200, $titleWidth), 36 * $u, 20 * $u, 1);
        $g->text($lines[0], $left, $bottom - (int) round(50 * $u), $size, 'bold', self::INK);
        $this->artistLine($g, $artist, $left, $bottom - (int) round(4 * $u), 19 * $u, $titleWidth);
    }

    private function storyFooter(Graphic $g, string $title, string $artist, float $u): void
    {
        $center = intdiv($g->width, 2);
        $top = (int) round($g->height * 0.42 + 560 * $u);
        [$size, $lines] = $g->fit($title, 'bold', (int) round(900 * $u), 54 * $u, 28 * $u, 2);
        $last = $g->lines($lines, $center, $top, $size, 'bold', self::INK, 'center');
        [$artistSize, $artistLines] = $g->fit($artist, 'regular', (int) round(860 * $u), 30 * $u, 18 * $u, 1);
        $g->text($artistLines[0], $center, $last + (int) round(64 * $u), $artistSize, 'regular', self::MUTED, 'center');

        $g->text('OUT NOW', $center, $g->height - (int) round(170 * $u), 86 * $u, 'bold', self::INK, 'center');
        $g->text(self::STORES, $center, $g->height - (int) round(100 * $u), 16 * $u, 'bold', self::INK, 'center', 0.92);
    }

    /**
     * Lucide "user" simgesinin sade karşılığı + sanatçı adı.
     */
    private function artistLine(Graphic $g, string $artist, int $x, int $baseline, float $size, int $maxWidth): void
    {
        $px = $size * 1.333;
        $iconCenter = (int) round($x + $px * 0.42);
        $g->circle($iconCenter, (int) round($baseline - $px * 0.88), (int) round($px * 0.62), self::INK, 0.85);
        imagefilledarc($g->image, $iconCenter, (int) round($baseline + $px * 0.02), (int) round($px * 0.95), (int) round($px * 0.85), 180, 360, $g->color(self::INK, 0.85), IMG_ARC_PIE);

        $textX = (int) round($x + $px * 1.2);
        [$fitted, $lines] = $g->fit($artist, 'regular', max(120, $maxWidth - ($textX - $x)), $size, $size * 0.7, 1);
        $g->text($lines[0], $textX, $baseline, $fitted, 'regular', self::INK);
    }

    private function logo(Graphic $g, int $right, int $top, int $height): void
    {
        $data = @file_get_contents(public_path('images/hova-music-logo.png'));
        $source = $data !== false ? @imagecreatefromstring($data) : false;

        if ($source === false) {
            return;
        }

        [$sx, $sy, $sw, $sh] = self::LOGO_GLYPH;
        $width = (int) round($height * $sw / $sh);
        $scaled = imagecreatetruecolor($width, $height);
        imagecopyresampled($scaled, $source, 0, 0, $sx, $sy, $width, $height, $sw, $sh);
        $left = $right - $width;

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $rgb = imagecolorat($scaled, $x, $y);
                $light = max(($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF) / 255;

                if ($light > 0.02) {
                    imagesetpixel($g->image, $left + $x, $top + $y, $g->color(self::INK, $light));
                }
            }
        }
    }

    /**
     * Kapağın renklerinden çok hafif bir zemin ışığı.
     */
    private function glow(Graphic $g, GdImage $cover): void
    {
        $tiny = imagecreatetruecolor(48, 48);
        imagecopyresampled($tiny, $cover, 0, 0, 0, 0, 48, 48, imagesx($cover), imagesy($cover));

        for ($i = 0; $i < 12; $i++) {
            imagefilter($tiny, IMG_FILTER_GAUSSIAN_BLUR);
        }

        imagefilter($tiny, IMG_FILTER_BRIGHTNESS, -70);
        $layer = imagescale($tiny, $g->width, $g->height, IMG_BICUBIC) ?: $tiny;
        imagecopymerge($g->image, $layer, 0, 0, 0, 0, $g->width, $g->height, 22);
    }

    private function placeholder(): GdImage
    {
        $g = new Graphic(600, 600);
        $g->gradient([22, 22, 27], [76, 59, 255], diagonal: true);

        return $g->image;
    }
}
