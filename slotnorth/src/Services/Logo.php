<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use finfo;
use SlotNorth\Core\Ids;

/** Checks what a file really is, then draws the picture again so that nothing hidden in it survives. */
final class Logo
{
    public const MAX_BYTES = 1_048_576;
    private const MAX_SIDE = 480;

    /** @return string|null the new file name, or null when the file is not a PNG or JPEG picture */
    public static function store(string $file, string $directory): ?string
    {
        $type = (new finfo(FILEINFO_MIME_TYPE))->file($file);
        $size = @getimagesize($file);
        if (!in_array($type, ['image/png', 'image/jpeg'], true) || $size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > 24_000_000) {
            return null;
        }
        $picture = $type === 'image/png' ? @imagecreatefrompng($file) : @imagecreatefromjpeg($file);
        if ($picture === false) {
            return null;
        }
        $scale = min(1, self::MAX_SIDE / max($size[0], $size[1]));
        [$width, $height] = [max(1, (int) round($size[0] * $scale)), max(1, (int) round($size[1] * $scale))];
        $copy = imagecreatetruecolor($width, $height);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $picture, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
        $name = Ids::publicId() . '.png';

        return imagepng($copy, $directory . '/' . $name) ? $name : null;
    }
}
