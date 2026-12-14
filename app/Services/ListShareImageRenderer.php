<?php

declare(strict_types=1);

namespace App\Services;

use GdImage;

/**
 * Draws a 1200x630 link-preview image: the title on the left and a poster wall on the right.
 */
final readonly class ListShareImageRenderer
{
    private const int WIDTH = 1200;

    private const int HEIGHT = 630;

    private const int MARGIN = 56;

    private const int TEXT_WIDTH = 480;

    private const int POSTER_WIDTH = 180;

    private const int POSTER_HEIGHT = 270;

    private const int GAP = 14;

    private const int COLUMNS = 3;

    private const int GRID_LEFT = 590;

    private const int TITLE_LINES = 4;

    /**
     * @param  list<GdImage> $posters At most six are drawn.
     * @return string        The image as JPEG bytes.
     */
    public function render(string $title, string $subtitle, array $posters): string
    {
        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagefill($canvas, 0, 0, $this->color($canvas, 3, 7, 18));

        foreach (array_slice($posters, 0, self::COLUMNS * 2) as $index => $poster) {
            $this->drawPoster($canvas, $poster, $index);
        }

        $this->drawText($canvas, $title, $subtitle);

        ob_start();
        imagejpeg($canvas, quality: 86);

        return (string) ob_get_clean();
    }

    /** Fills the poster's cell, cropping whatever does not fit its 2:3 shape. */
    private function drawPoster(GdImage $canvas, GdImage $poster, int $index): void
    {
        $width = imagesx($poster);
        $height = imagesy($poster);
        $cropWidth = (int) min($width, $height * self::POSTER_WIDTH / self::POSTER_HEIGHT);
        $cropHeight = (int) min($height, $width * self::POSTER_HEIGHT / self::POSTER_WIDTH);
        $top = intdiv(self::HEIGHT - 2 * self::POSTER_HEIGHT - self::GAP, 2);

        imagecopyresampled(
            $canvas,
            $poster,
            self::GRID_LEFT + ($index % self::COLUMNS) * (self::POSTER_WIDTH + self::GAP),
            $top + intdiv($index, self::COLUMNS) * (self::POSTER_HEIGHT + self::GAP),
            intdiv($width - $cropWidth, 2),
            intdiv($height - $cropHeight, 2),
            self::POSTER_WIDTH,
            self::POSTER_HEIGHT,
            $cropWidth,
            $cropHeight,
        );
    }

    private function drawText(GdImage $canvas, string $title, string $subtitle): void
    {
        $bold = resource_path('fonts/Figtree-Bold.ttf');
        $extraBold = resource_path('fonts/Figtree-ExtraBold.ttf');
        [$size, $lines] = $this->fit($title, $extraBold);
        $lineHeight = (int) round($size * 1.4);
        $top = intdiv(self::HEIGHT - count($lines) * $lineHeight, 2);

        imagettftext($canvas, 20, 0, self::MARGIN, self::MARGIN + 24, $this->color($canvas, 98, 141, 255), $bold, 'MOVIE GURU');

        foreach ($lines as $number => $line) {
            imagettftext($canvas, $size, 0, self::MARGIN, $top + $number * $lineHeight + $size, $this->color($canvas, 255, 255, 255), $extraBold, $line);
        }

        imagettftext($canvas, 20, 0, self::MARGIN, self::HEIGHT - self::MARGIN, $this->color($canvas, 156, 163, 175), $bold, $subtitle);
    }

    /**
     * The largest title size whose wrapped lines fit the text column.
     *
     * @return array{int, list<string>}
     */
    private function fit(string $title, string $font): array
    {
        $size = 54;
        $lines = $this->wrap($title, $font, $size);

        while (count($lines) > self::TITLE_LINES && $size > 30) {
            $size -= 4;
            $lines = $this->wrap($title, $font, $size);
        }

        return [$size, $lines];
    }

    /**
     * @return list<string>
     */
    private function wrap(string $text, string $font, int $size): array
    {
        $lines = [];
        $line = '';

        foreach (explode(' ', $text) as $word) {
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            $box = imagettfbbox($size, 0, $font, $candidate);

            if ($line !== '' && $box !== false && $box[2] - $box[0] > self::TEXT_WIDTH) {
                $lines[] = $line;
                $candidate = $word;
            }

            $line = $candidate;
        }

        return [...$lines, $line];
    }

    /**
     * @param int<0, 255> $red
     * @param int<0, 255> $green
     * @param int<0, 255> $blue
     */
    private function color(GdImage $canvas, int $red, int $green, int $blue): int
    {
        return (int) imagecolorallocate($canvas, $red, $green, $blue);
    }
}
