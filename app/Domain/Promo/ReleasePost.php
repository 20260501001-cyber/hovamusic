<?php

namespace App\Domain\Promo;

use App\Support\Images\Graphic;
use GdImage;

/**
 * Instagram için "OUT NOW" paylaşım görseli: siyah zemin, sol üstte şirket adı,
 * sağ üstte logo ve alan adı, ortada hafif döndürülmüş yuvarlak köşeli kapak,
 * sol altta yayın adı ve sanatçı, sağ altta "OUT NOW" ve mağaza logoları.
 * Ölçüler 1080 px genişliğe göredir; dikey biçimlerde alt kısım alta sabitlenir.
 */
class ReleasePost
{
    public const FORMATS = [
        'square' => [1080, 1080],
        'portrait' => [1080, 1350],
        'story' => [1080, 1920],
    ];

    private const BG = [0, 0, 0];

    private const INK = [255, 255, 255];

    /** Logo dosyasında "H" harfinin kutusu (512 px kare görsel). */
    private const LOGO_GLYPH = [172, 169, 158, 173];

    public function render(?string $coverPath, string $title, string $artist, string $format = 'square', string $company = 'Hova Network Ltd.'): string
    {
        [$width, $height] = self::FORMATS[$format] ?? self::FORMATS['square'];
        $u = $width / 1080;
        $g = new Graphic($width, $height, self::BG);

        $g->text($company, $this->px(95, $u), $this->px(90, $u), $this->pt(30, $u), 'semibold', self::INK);
        $logoHeight = $this->px(86, $u);
        $logoRight = $this->px(1020, $u);
        $logoWidth = $this->logo($g, $logoRight, $this->px(20, $u), $logoHeight);
        $g->text('hovamusic.com', $logoRight - intdiv($logoWidth, 2), $this->px(136, $u), $this->pt(21, $u), 'regular', self::INK, 'center');

        [$cardSize, $cardY] = match ($format) {
            'portrait' => [760, 600],
            'story' => [900, 860],
            default => [708, 540],
        };
        $cover = $coverPath !== null ? Graphic::squareFromFile($coverPath, 1400) : null;
        $g->placeCard($cover ?? $this->placeholder(), $this->px(560, $u), $this->px($cardY, $u), $this->px($cardSize, $u), $this->px($cardSize * 0.036, $u), 5.0, 0.55);

        $this->footer($g, $title, $artist, $u);

        return $g->png();
    }

    private function footer(Graphic $g, string $title, string $artist, float $u): void
    {
        $bottom = $g->height;
        $right = $this->px(1052, $u);

        $outNow = 'OUT NOW';
        $outWidth = $this->px(440, $u);
        $outSize = $this->pt(100, $u);

        while ($g->textWidth($outNow, $outSize, 'black') > $outWidth) {
            $outSize *= 0.98;
        }

        $g->text($outNow, $right, $bottom - $this->px(78, $u), $outSize, 'black', self::INK, 'right');
        $storesWidth = $g->textWidth($outNow, $outSize, 'black');
        $storesHeight = (int) round($storesWidth * 96 / 1233);
        $g->layerFile(resource_path('images/stores-row.png'), $right - $storesWidth, $bottom - $this->px(54, $u) + intdiv($this->px(30, $u) - $storesHeight, 2), $storesWidth, $storesHeight);

        $left = $this->px(70, $u);
        $maxWidth = $right - $storesWidth - $this->px(50, $u) - $left;
        [$titleSize, $titleLines] = $g->fit($title, 'bold', $maxWidth, $this->pt(66, $u), $this->pt(36, $u), 1);
        $g->text($titleLines[0], $left, $bottom - $this->px(78, $u), $titleSize, 'bold', self::INK);
        [$artistSize, $artistLines] = $g->fit($artist, 'regular', $maxWidth, $this->pt(38, $u), $this->pt(24, $u), 1);
        $g->text($artistLines[0], $left, $bottom - $this->px(32, $u), $artistSize, 'regular', self::INK);
    }

    /**
     * Logodaki "H" harfini beyaz olarak çizer; genişliği döndürür.
     */
    private function logo(Graphic $g, int $right, int $top, int $height): int
    {
        $data = @file_get_contents(public_path('images/hova-music-logo.png'));
        $source = $data !== false ? @imagecreatefromstring($data) : false;

        if ($source === false) {
            return 0;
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

        return $width;
    }

    private function px(float $value, float $u): int
    {
        return (int) round($value * $u);
    }

    /**
     * Piksel yüksekliğini GD puntosuna çevirir.
     */
    private function pt(float $pixels, float $u): float
    {
        return $pixels * $u / 1.333;
    }

    private function placeholder(): GdImage
    {
        $g = new Graphic(600, 600);
        $g->gradient([22, 22, 27], [76, 59, 255], diagonal: true);

        return $g->image;
    }
}
