<?php

namespace App\Support\Images;

use GdImage;
use RuntimeException;

/**
 * Kapak ve paylaşım görselleri için GD çizim yardımcısı: RGB renkler, Archivo'nun
 * sabit kesimleri, sığdırılan yazı, gradyan, yuvarlak köşeli, döndürülmüş ve
 * gölgeli görsel yerleştirme. Renkler görselin içeriğidir (kullanıcının seçtiği
 * palet); arayüz renkleri için tokenlar geçerlidir.
 */
final class Graphic
{
    public const FONTS = [
        'regular' => 'Archivo-Regular.ttf',
        'bold' => 'Archivo-Bold.ttf',
        'condensed' => 'Archivo-CondensedBlack.ttf',
        'expanded' => 'Archivo-ExpandedLight.ttf',
        'serif' => 'Cinzel-Bold.ttf',
        'serif_black' => 'Cinzel-Black.ttf',
        'gothic' => 'UnifrakturMaguntia.ttf',
    ];

    /** Yazı tipinde olmayan harfler; metinde geçerse yedek yazı tipi kullanılır. */
    private const MISSING = ['gothic' => ['Ş', 'ş', 'Ğ', 'ğ', 'İ', 'ı']];

    private const FALLBACK = ['gothic' => 'serif_black'];

    /** @var array<string, GdImage> */
    private static array $assets = [];

    public readonly GdImage $image;

    /**
     * @param  array{int, int, int}  $background
     */
    public function __construct(public readonly int $width, public readonly int $height, array $background = [0, 0, 0])
    {
        $this->image = self::blank($width, $height);
        imagefilledrectangle($this->image, 0, 0, $width, $height, $this->color($background));
    }

    /**
     * Metni çizebilecek yazı tipi: gerekli harf yoksa yedeğe geçer.
     */
    public static function fontFor(string $text, string $font): string
    {
        foreach (self::MISSING[$font] ?? [] as $char) {
            if (str_contains($text, $char)) {
                return self::FALLBACK[$font];
            }
        }

        return $font;
    }

    public static function fontPath(string $font): string
    {
        return resource_path('fonts/'.(self::FONTS[$font] ?? self::FONTS['regular']));
    }

    /**
     * @param  array{int, int, int}  $rgb
     * @param  float  $opacity  0 (saydam) – 1 (opak)
     */
    public function color(array $rgb, float $opacity = 1.0): int
    {
        return imagecolorallocatealpha($this->image, $rgb[0], $rgb[1], $rgb[2], (int) round(127 * (1 - max(0.0, min(1.0, $opacity)))));
    }

    /**
     * @param  array{int, int, int}  $from
     * @param  array{int, int, int}  $to
     */
    public function gradient(array $from, array $to, bool $diagonal = false): void
    {
        $steps = $diagonal ? $this->width + $this->height : $this->height;

        for ($i = 0; $i < $steps; $i++) {
            $t = $i / max(1, $steps - 1);
            $color = $this->color(self::mix($from, $to, $t));

            if ($diagonal) {
                imageline($this->image, $i, 0, $i - $this->height, $this->height, $color);
                imageline($this->image, $i + 1, 0, $i + 1 - $this->height, $this->height, $color);
            } else {
                imageline($this->image, 0, $i, $this->width, $i, $color);
            }
        }
    }

    /**
     * Dikey saydamlık geçişi: $fromY'de saydam, $toY'de $maxOpacity.
     *
     * @param  array{int, int, int}  $rgb
     */
    public function fade(int $fromY, int $toY, array $rgb, float $maxOpacity): void
    {
        $span = max(1, $toY - $fromY);

        for ($y = $fromY; $y < $toY; $y++) {
            imageline($this->image, 0, $y, $this->width, $y, $this->color($rgb, $maxOpacity * (($y - $fromY) / $span)));
        }
    }

    /**
     * @param  array{int, int, int}  $rgb
     */
    public function rect(int $x1, int $y1, int $x2, int $y2, array $rgb, float $opacity = 1.0): void
    {
        imagefilledrectangle($this->image, $x1, $y1, $x2, $y2, $this->color($rgb, $opacity));
    }

    /**
     * @param  array{int, int, int}  $rgb
     */
    public function circle(int $cx, int $cy, int $diameter, array $rgb, float $opacity = 1.0): void
    {
        imagefilledellipse($this->image, $cx, $cy, $diameter, $diameter, $this->color($rgb, $opacity));
    }

    /**
     * @param  array{int, int, int}  $rgb
     * @param  'left'|'center'|'right'  $align
     */
    public function text(string $text, int $x, int $baseline, float $size, string $font, array $rgb, string $align = 'left', float $opacity = 1.0): void
    {
        $width = $this->textWidth($text, $size, $font);
        $x = match ($align) {
            'center' => (int) round($x - $width / 2),
            'right' => $x - $width,
            default => $x,
        };

        imagettftext($this->image, $size, 0, $x, $baseline, $this->color($rgb, $opacity), self::fontPath($font), $text);
    }

    /**
     * Satırları alt alta yazar; son satırın taban çizgisini döndürür.
     *
     * @param  list<string>  $lines
     * @param  array{int, int, int}  $rgb
     * @param  'left'|'center'|'right'  $align
     */
    public function lines(array $lines, int $x, int $baseline, float $size, string $font, array $rgb, string $align = 'left', float $leading = 1.05, float $opacity = 1.0): int
    {
        foreach ($lines as $i => $line) {
            $this->text($line, $x, (int) round($baseline + $i * $size * $leading * 1.333), $size, $font, $rgb, $align, $opacity);
        }

        return (int) round($baseline + (count($lines) - 1) * $size * $leading * 1.333);
    }

    /**
     * Satır yüksekliği (piksel) — punto değerinden.
     */
    public static function lineHeight(float $size, float $leading = 1.05): float
    {
        return $size * $leading * 1.333;
    }

    public function textWidth(string $text, float $size, string $font): int
    {
        $box = imagettfbbox($size, 0, self::fontPath($font), $text);

        return $box === false ? 0 : abs($box[2] - $box[0]);
    }

    /**
     * Metni en fazla $maxLines satıra bölüp genişliğe sığan en büyük puntoyu bulur.
     *
     * @return array{float, list<string>}
     */
    public function fit(string $text, string $font, int $maxWidth, float $maxSize, float $minSize, int $maxLines = 2): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        for ($size = $maxSize; $size > $minSize; $size *= 0.94) {
            $lines = $this->wrap($text, $size, $font, $maxWidth);

            if (count($lines) <= $maxLines && max(array_map(fn (string $line): int => $this->textWidth($line, $size, $font), $lines)) <= $maxWidth) {
                return [$size, $lines];
            }
        }

        $lines = $this->wrap($text, $minSize, $font, $maxWidth);

        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = rtrim(mb_substr($lines[$maxLines - 1], 0, max(1, mb_strlen($lines[$maxLines - 1]) - 1))).'…';
        }

        foreach ($lines as $i => $line) {
            while (mb_strlen($line) > 1 && $this->textWidth($line, $minSize, $font) > $maxWidth) {
                $line = rtrim(mb_substr($line, 0, -2)).'…';
            }

            $lines[$i] = $line;
        }

        return [$minSize, $lines];
    }

    /**
     * Dosyadaki görseli kare kırpıp verilen kutuya yerleştirir.
     */
    public function placeCover(string $path, int $x, int $y, int $size): bool
    {
        $square = self::squareFromFile($path, $size);

        if ($square === null) {
            return false;
        }

        imagecopy($this->image, $square, $x, $y, 0, 0, $size, $size);

        return true;
    }

    /**
     * Kare görseli yuvarlak köşeli, döndürülmüş ve gölgeli yerleştirir; merkez ($cx, $cy).
     */
    public function placeCard(GdImage $square, int $cx, int $cy, int $size, int $radius, float $angle, float $shadowOpacity = 0.6): void
    {
        $card = self::blank($size, $size, transparent: true);
        imagecopyresampled($card, $square, 0, 0, 0, 0, $size, $size, imagesx($square), imagesy($square));
        self::roundCorners($card, $radius);

        $this->shadow($cx, $cy + (int) round($size * 0.025), $size, $angle, $shadowOpacity);
        $this->pasteRotated($card, $cx, $cy, $angle);
    }

    /**
     * Harf aralıklı yazı ("A R T I S T" görünümü); $tracking punto oranıdır.
     *
     * @param  array{int, int, int}  $rgb
     * @param  'left'|'center'|'right'  $align
     */
    public function tracked(string $text, int $x, int $baseline, float $size, string $font, array $rgb, string $align = 'left', float $tracking = 0.4, float $opacity = 1.0): void
    {
        $width = $this->trackedWidth($text, $size, $font, $tracking);
        $cursor = match ($align) {
            'center' => $x - $width / 2,
            'right' => $x - $width,
            default => $x,
        };
        $color = $this->color($rgb, $opacity);

        foreach (mb_str_split($text) as $char) {
            imagettftext($this->image, $size, 0, (int) round($cursor), $baseline, $color, self::fontPath($font), $char);
            $cursor += $this->textWidth($char === ' ' ? '  ' : $char, $size, $font) + $size * $tracking;
        }
    }

    public function trackedWidth(string $text, float $size, string $font, float $tracking): int
    {
        $width = 0.0;

        foreach (mb_str_split($text) as $char) {
            $width += $this->textWidth($char === ' ' ? '  ' : $char, $size, $font) + $size * $tracking;
        }

        return (int) round(max(0.0, $width - $size * $tracking));
    }

    /**
     * Döndürülmüş yazı (derece, saat yönünün tersi).
     *
     * @param  array{int, int, int}  $rgb
     */
    public function angledText(string $text, int $x, int $baseline, float $size, string $font, array $rgb, float $angle): void
    {
        imagettftext($this->image, $size, $angle, $x, $baseline, $this->color($rgb), self::fontPath($font), $text);
    }

    /**
     * @param  list<array{int, int}>  $points
     * @param  array{int, int, int}  $rgb
     */
    public function polygon(array $points, array $rgb, float $opacity = 1.0): void
    {
        imagefilledpolygon($this->image, array_merge(...$points), $this->color($rgb, $opacity));
    }

    /**
     * resources/images/artwork altındaki saydam PNG katmanını kutuya yerleştirir.
     * $tint verilirse (siyah çizilmiş katmanlarda) katman o renge boyanır.
     *
     * @param  array{int, int, int}|null  $tint
     */
    public function layer(string $name, int $x, int $y, int $width, int $height, ?array $tint = null, float $angle = 0.0): void
    {
        $source = self::asset($name);
        $scaled = self::blank($width, $height, transparent: true);
        imagealphablending($scaled, false);
        imagecopyresampled($scaled, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
        imagealphablending($scaled, true);

        if ($tint !== null) {
            imagefilter($scaled, IMG_FILTER_COLORIZE, $tint[0], $tint[1], $tint[2]);
        }

        if ($angle != 0.0) {
            $this->pasteRotated($scaled, $x + intdiv($width, 2), $y + intdiv($height, 2), $angle);

            return;
        }

        imagecopy($this->image, $scaled, $x, $y, 0, 0, $width, $height);
    }

    /**
     * Doku katmanını bütün yüzeye döşer (ölçekleyerek).
     */
    public function cover(string $name): void
    {
        $this->layer($name, 0, 0, $this->width, $this->height);
    }

    /**
     * Kenarlardan içeri doğru koyulaşma.
     */
    public function vignette(float $strength = 0.7): void
    {
        $size = 64;
        $mask = self::blank($size, $size, transparent: true);
        imagealphablending($mask, false);

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $distance = sqrt((($x + 0.5) / $size - 0.5) ** 2 + (($y + 0.5) / $size - 0.5) ** 2) / 0.7071;
                $opacity = $strength * max(0.0, min(1.0, ($distance - 0.35) / 0.65)) ** 1.6;
                imagesetpixel($mask, $x, $y, imagecolorallocatealpha($mask, 0, 0, 0, (int) round(127 * (1 - $opacity))));
            }
        }

        $full = self::blank($this->width, $this->height, transparent: true);
        imagealphablending($full, false);
        imagecopyresampled($full, $mask, 0, 0, 0, 0, $this->width, $this->height, $size, $size);
        imagealphablending($full, true);
        imagecopy($this->image, $full, 0, 0, 0, 0, $this->width, $this->height);
    }

    /**
     * Yumuşak renkli ışık halesi.
     *
     * @param  array{int, int, int}  $rgb
     */
    public function glow(int $cx, int $cy, int $diameter, array $rgb, float $opacity): void
    {
        $size = 64;
        $mask = self::blank($size, $size, transparent: true);
        imagealphablending($mask, false);

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $distance = sqrt((($x + 0.5) / $size - 0.5) ** 2 + (($y + 0.5) / $size - 0.5) ** 2) * 2;
                $alpha = $opacity * max(0.0, 1 - $distance) ** 2;
                imagesetpixel($mask, $x, $y, imagecolorallocatealpha($mask, $rgb[0], $rgb[1], $rgb[2], (int) round(127 * (1 - $alpha))));
            }
        }

        $full = self::blank($diameter, $diameter, transparent: true);
        imagealphablending($full, false);
        imagecopyresampled($full, $mask, 0, 0, 0, 0, $diameter, $diameter, $size, $size);
        imagealphablending($full, true);
        imagecopy($this->image, $full, $cx - intdiv($diameter, 2), $cy - intdiv($diameter, 2), 0, 0, $diameter, $diameter);
    }

    /**
     * Kenarlardan içeri uzanan dallı çatlaklar; aynı tohum aynı çatlakları verir.
     *
     * @param  array{int, int, int}  $rgb
     */
    public function cracks(int $seed, int $count, array $rgb, float $opacity, float $scale): void
    {
        mt_srand($seed);
        $color = $this->color($rgb, $opacity);

        for ($i = 0; $i < $count; $i++) {
            $edge = mt_rand(0, 3);
            [$x, $y, $angle] = match ($edge) {
                0 => [mt_rand(0, $this->width), 0, M_PI / 2],
                1 => [$this->width, mt_rand(0, $this->height), M_PI],
                2 => [mt_rand(0, $this->width), $this->height, -M_PI / 2],
                default => [0, mt_rand(0, $this->height), 0.0],
            };
            $this->crack((float) $x, (float) $y, $angle, (int) round(mt_rand(18, 34)), $scale, $color, 3.0);
        }

        mt_srand();
    }

    public function png(): string
    {
        ob_start();
        imagepng($this->image, null, 6);

        return (string) ob_get_clean();
    }

    public function jpeg(int $quality = 90): string
    {
        ob_start();
        imagejpeg($this->image, null, $quality);

        return (string) ob_get_clean();
    }

    /**
     * Dosyadan kare kırpılmış görsel; okunamazsa null.
     */
    public static function squareFromFile(string $path, int $size): ?GdImage
    {
        $data = @file_get_contents($path);
        $source = $data !== false ? @imagecreatefromstring($data) : false;

        if ($source === false) {
            return null;
        }

        $side = min(imagesx($source), imagesy($source));
        $square = self::blank($size, $size);
        imagecopyresampled($square, $source, 0, 0, intdiv(imagesx($source) - $side, 2), intdiv(imagesy($source) - $side, 2), $size, $size, $side, $side);

        return $square;
    }

    /**
     * @param  array{int, int, int}  $from
     * @param  array{int, int, int}  $to
     * @return array{int, int, int}
     */
    public static function mix(array $from, array $to, float $t): array
    {
        return [
            (int) round($from[0] + ($to[0] - $from[0]) * $t),
            (int) round($from[1] + ($to[1] - $from[1]) * $t),
            (int) round($from[2] + ($to[2] - $from[2]) * $t),
        ];
    }

    /**
     * Kartın altına yumuşak gölge: gri tonlu maske bulanıklaştırılıp döndürülür,
     * koyuluğu saydamlık olarak siyaha uygulanır.
     */
    private function shadow(int $cx, int $cy, int $size, float $angle, float $opacity): void
    {
        $scale = 6;
        $pad = (int) round($size * 0.14);
        $full = $size + 2 * $pad;
        $small = max(8, intdiv($full, $scale));
        $mask = imagecreatetruecolor($small, $small);
        imagefilledrectangle($mask, 0, 0, $small, $small, imagecolorallocate($mask, 255, 255, 255));
        $inset = (int) round($pad / $scale);
        imagefilledrectangle($mask, $inset, $inset, $small - $inset, $small - $inset, imagecolorallocate($mask, 0, 0, 0));

        for ($i = 0; $i < 14; $i++) {
            imagefilter($mask, IMG_FILTER_GAUSSIAN_BLUR);
        }

        $mask = imagescale($mask, $full, $full, IMG_BICUBIC) ?: $mask;
        $mask = $angle == 0.0 ? $mask : (imagerotate($mask, $angle, imagecolorallocate($mask, 255, 255, 255)) ?: $mask);
        $width = imagesx($mask);
        $height = imagesy($mask);
        $left = $cx - intdiv($width, 2);
        $top = $cy - intdiv($height, 2);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $dark = 1 - (imagecolorat($mask, $x, $y) & 0xFF) / 255;

                if ($dark > 0.01) {
                    imagesetpixel($this->image, $left + $x, $top + $y, $this->color([0, 0, 0], $dark * $opacity));
                }
            }
        }
    }

    private function crack(float $x, float $y, float $angle, int $steps, float $scale, int $color, float $thickness): void
    {
        for ($i = 0; $i < $steps; $i++) {
            $angle += (mt_rand(-100, 100) / 100) * 0.55;
            $length = mt_rand(8, 22) * $scale;
            $nx = $x + cos($angle) * $length;
            $ny = $y + sin($angle) * $length;
            imagesetthickness($this->image, max(1, (int) round($thickness * $scale * (1 - $i / ($steps + 4)))));
            imageline($this->image, (int) $x, (int) $y, (int) $nx, (int) $ny, $color);

            if ($thickness > 1.5 && mt_rand(0, 100) < 14) {
                $this->crack($nx, $ny, $angle + (mt_rand(0, 1) ? 0.9 : -0.9), (int) ($steps / 3), $scale, $color, $thickness / 2);
            }

            [$x, $y] = [$nx, $ny];
        }

        imagesetthickness($this->image, 1);
    }

    private static function asset(string $name): GdImage
    {
        if (! isset(self::$assets[$name])) {
            $image = @imagecreatefrompng(resource_path('images/artwork/'.basename($name).'.png'));

            if ($image === false) {
                throw new RuntimeException('Görsel katmanı bulunamadı: '.$name);
            }

            imagealphablending($image, true);
            imagesavealpha($image, true);
            self::$assets[$name] = $image;
        }

        return self::$assets[$name];
    }

    private function pasteRotated(GdImage $layer, int $cx, int $cy, float $angle): void
    {
        $rotated = $angle == 0.0 ? $layer : imagerotate($layer, $angle, imagecolorallocatealpha($layer, 0, 0, 0, 127));

        if ($rotated === false) {
            throw new RuntimeException('Görsel döndürülemedi.');
        }

        imagealphablending($rotated, false);
        imagesavealpha($rotated, true);
        imagecopy($this->image, $rotated, $cx - intdiv(imagesx($rotated), 2), $cy - intdiv(imagesy($rotated), 2), 0, 0, imagesx($rotated), imagesy($rotated));
    }

    private static function blank(int $width, int $height, bool $transparent = false): GdImage
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));

        if ($image === false) {
            throw new RuntimeException('Görsel oluşturulamadı.');
        }

        if ($transparent) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocatealpha($image, 0, 0, 0, 127));
        }

        imagealphablending($image, true);

        return $image;
    }

    /**
     * Köşeleri kenar yumuşatmalı olarak saydamlaştırır.
     */
    private static function roundCorners(GdImage $image, int $radius): void
    {
        $width = imagesx($image);
        $height = imagesy($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        foreach ([[0, 0], [$width - $radius, 0], [0, $height - $radius], [$width - $radius, $height - $radius]] as [$ox, $oy]) {
            $centerX = $ox === 0 ? $radius : $width - $radius;
            $centerY = $oy === 0 ? $radius : $height - $radius;

            for ($y = $oy; $y < $oy + $radius; $y++) {
                for ($x = $ox; $x < $ox + $radius; $x++) {
                    $distance = sqrt(($x + 0.5 - $centerX) ** 2 + ($y + 0.5 - $centerY) ** 2);
                    $coverage = max(0.0, min(1.0, $radius - $distance + 0.5));

                    if ($coverage >= 1.0) {
                        continue;
                    }

                    $rgba = imagecolorat($image, $x, $y);
                    $alpha = ($rgba >> 24) & 0x7F;
                    $newAlpha = (int) round(127 - (127 - $alpha) * $coverage);
                    imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, ($rgba >> 16) & 0xFF, ($rgba >> 8) & 0xFF, $rgba & 0xFF, $newAlpha));
                }
            }
        }

        imagealphablending($image, true);
    }

    /**
     * @return list<string>
     */
    private function wrap(string $text, float $size, string $font, int $maxWidth): array
    {
        $lines = [];
        $current = '';

        foreach (preg_split('/\s+/u', $text) ?: [] as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;

            if ($current !== '' && $this->textWidth($candidate, $size, $font) > $maxWidth) {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $candidate;
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines === [] ? [''] : $lines;
    }
}
