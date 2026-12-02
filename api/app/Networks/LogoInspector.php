<?php

namespace App\Networks;

use Throwable;

/**
 * Looks at an uploaded logo: its shape, and whether it was drawn for a dark
 * background. A white wordmark on a transparent background disappears on a
 * white page, so such a logo gets a dark plate behind it by default. The
 * administrator can change that choice.
 */
class LogoInspector
{
    public const PLATES = ['none', 'dark', 'light'];

    /** Width divided by height, or null when the file cannot be read. */
    public static function ratio(string $path): ?float
    {
        $size = @getimagesize($path);

        return $size && $size[1] > 0 ? round($size[0] / $size[1], 3) : null;
    }

    public static function suggestedPlate(string $path): string
    {
        if (! function_exists('imagecreatefromstring')) {
            return 'none';
        }

        try {
            $image = @imagecreatefromstring((string) file_get_contents($path));

            if (! $image) {
                return 'none';
            }

            // A small copy is plenty to judge by, and keeps this quick.
            $width = 48;
            $height = max(1, (int) round(imagesy($image) * $width / max(1, imagesx($image))));
            $small = imagecreatetruecolor($width, $height);
            imagealphablending($small, false);
            imagesavealpha($small, true);
            imagecopyresampled($small, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

            $clear = $solid = $light = 0;

            for ($x = 0; $x < $width; $x++) {
                for ($y = 0; $y < $height; $y++) {
                    $pixel = imagecolorat($small, $x, $y);

                    // GD alpha runs from 0 (solid) to 127 (fully see-through).
                    if ((($pixel >> 24) & 0x7F) > 90) {
                        $clear++;

                        continue;
                    }

                    $solid++;
                    $luma = (0.2126 * (($pixel >> 16) & 0xFF) + 0.7152 * (($pixel >> 8) & 0xFF) + 0.0722 * ($pixel & 0xFF)) / 255;

                    if ($luma > 0.85) {
                        $light++;
                    }
                }
            }

            // No see-through area: the logo brings its own background.
            if ($solid === 0 || $clear < 0.1 * ($clear + $solid)) {
                return 'none';
            }

            return $light / $solid > 0.2 ? 'dark' : 'none';
        } catch (Throwable) {
            return 'none';
        }
    }
}
