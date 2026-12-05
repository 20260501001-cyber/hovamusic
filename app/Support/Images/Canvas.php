<?php

namespace App\Support\Images;

use GdImage;
use RuntimeException;

/**
 * Sunucuda üretilen paylaşım görselleri için küçük GD yardımcısı. Renkler
 * resources/css/tokens.css'teki koyu tema tokenlarının karşılığıdır; CSS'e erişimi
 * olmayan görsel üretiminde tek kaynak burasıdır.
 */
final class Canvas
{
    /** tokens.css koyu tema: --bg, --surface, --ink, --ink-muted, --accent, --accent-tint */
    public const PALETTE = [
        'bg' => [11, 11, 14],
        'surface' => [22, 22, 27],
        'ink' => [242, 241, 239],
        'muted' => [160, 158, 168],
        'accent' => [76, 59, 255],
        'accent_tint' => [156, 148, 255],
    ];

    public readonly GdImage $image;

    public function __construct(public readonly int $width, public readonly int $height, string $background = 'bg')
    {
        $image = imagecreatetruecolor($width, $height);

        if ($image === false) {
            throw new RuntimeException('Görsel oluşturulamadı.');
        }

        $this->image = $image;
        imagealphablending($this->image, true);
        imagefilledrectangle($this->image, 0, 0, $width, $height, $this->color($background));
    }

    public static function font(): string
    {
        return resource_path('fonts/Archivo.ttf');
    }

    public function color(string $name, int $alpha = 0): int
    {
        [$r, $g, $b] = self::PALETTE[$name];

        return imagecolorallocatealpha($this->image, $r, $g, $b, $alpha);
    }

    /**
     * Görseli kare kırpıp verilen kutuya yerleştirir.
     */
    public function placeSquare(string $path, int $x, int $y, int $size): bool
    {
        $data = @file_get_contents($path);
        $source = $data !== false ? @imagecreatefromstring($data) : false;

        if ($source === false) {
            return false;
        }

        $side = min(imagesx($source), imagesy($source));
        $sx = intdiv(imagesx($source) - $side, 2);
        $sy = intdiv(imagesy($source) - $side, 2);
        imagecopyresampled($this->image, $source, $x, $y, $sx, $sy, $size, $size, $side, $side);
        imagedestroy($source);

        return true;
    }

    /**
     * Alttan yukarı koyulaşan geçiş (yazının okunması için).
     */
    public function shade(int $fromY, int $toY, string $color = 'bg', int $maxOpacity = 110): void
    {
        $span = max(1, $toY - $fromY);

        for ($y = $fromY; $y < $toY; $y++) {
            $opacity = (int) round($maxOpacity * (($y - $fromY) / $span));
            imageline($this->image, 0, $y, $this->width, $y, $this->color($color, 127 - min(127, $opacity)));
        }
    }

    public function rect(int $x1, int $y1, int $x2, int $y2, string $color, int $alpha = 0): void
    {
        imagefilledrectangle($this->image, $x1, $y1, $x2, $y2, $this->color($color, $alpha));
    }

    /**
     * Metni verilen genişliğe sığacak şekilde satırlara böler ve yazar. Son satırın
     * alt çizgisinin y değerini döndürür.
     */
    public function text(string $text, int $x, int $y, float $size, string $color = 'ink', ?int $maxWidth = null, int $maxLines = 3, float $lineHeight = 1.15): int
    {
        $lines = $maxWidth !== null ? $this->wrap($text, $size, $maxWidth, $maxLines) : [$text];

        foreach ($lines as $i => $line) {
            imagettftext($this->image, $size, 0, $x, (int) round($y + $i * $size * $lineHeight * 1.33), $this->color($color), self::font(), $line);
        }

        return (int) round($y + (count($lines) - 1) * $size * $lineHeight * 1.33);
    }

    public function textWidth(string $text, float $size): int
    {
        $box = imagettfbbox($size, 0, self::font(), $text);

        return $box === false ? 0 : abs($box[2] - $box[0]);
    }

    public function jpeg(int $quality = 85): string
    {
        ob_start();
        imagejpeg($this->image, null, $quality);

        return (string) ob_get_clean();
    }

    public function png(): string
    {
        ob_start();
        imagepng($this->image, null, 6);

        return (string) ob_get_clean();
    }

    /**
     * @return list<string>
     */
    private function wrap(string $text, float $size, int $maxWidth, int $maxLines): array
    {
        $lines = [];
        $current = '';

        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;

            if ($current !== '' && $this->textWidth($candidate, $size) > $maxWidth) {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $candidate;
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = rtrim(mb_substr($lines[$maxLines - 1], 0, max(1, mb_strlen($lines[$maxLines - 1]) - 1))).'…';
        }

        return $lines;
    }
}
