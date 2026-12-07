<?php

declare(strict_types=1);

namespace Vmr\Prototype\Tests;

/**
 * Neutral, generated test images: colour gradients and shapes, no people.
 * Generated at run time; no image files are stored in the repository.
 */
final class TestImage
{
    public static function jpeg(int $seed, int $w = 320, int $h = 240): string
    {
        mt_srand($seed);
        $img = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y++) {
            $c = imagecolorallocate($img, (int) (255 * $y / $h), mt_rand(60, 200), 255 - (int) (255 * $y / $h));
            imageline($img, 0, $y, $w, $y, $c);
        }
        for ($i = 0; $i < 6; $i++) {
            $c = imagecolorallocate($img, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
            imagefilledellipse($img, mt_rand(0, $w), mt_rand(0, $h), mt_rand(20, 120), mt_rand(20, 120), $c);
        }
        return self::encode($img, 90);
    }

    public static function recompress(string $jpeg, int $quality): string
    {
        return self::encode(imagecreatefromstring($jpeg), $quality);
    }

    public static function crop(string $jpeg): string
    {
        $img = imagecreatefromstring($jpeg);
        return self::encode(imagecrop($img, ['x' => 10, 'y' => 10, 'width' => imagesx($img) - 20, 'height' => imagesy($img) - 20]), 90);
    }

    private static function encode(\GdImage $img, int $quality): string
    {
        ob_start();
        imagejpeg($img, null, $quality);
        return (string) ob_get_clean();
    }
}
