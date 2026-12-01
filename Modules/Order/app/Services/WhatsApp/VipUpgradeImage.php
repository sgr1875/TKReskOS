<?php

namespace Modules\Order\Services\WhatsApp;

use RuntimeException;

/**
 * Prepares the VIP upgrade artwork for WhatsApp: resized to 1080 px wide (WhatsApp's full-screen width)
 * and re-encoded as a compact JPEG, so the chat shows it sharp without a multi-MB PNG upload.
 */
class VipUpgradeImage
{
    public const SOURCE = 'images/VIP_Upgrade.png';

    private const WIDTH = 1080;

    private const QUALITY = 85;

    /** @return string JPEG bytes */
    public static function jpeg(): string
    {
        $path = public_path(self::SOURCE);
        if (! is_file($path)) {
            throw new RuntimeException('VIP upgrade image not found: '.$path);
        }

        $src = @imagecreatefrompng($path);
        if ($src === false) {
            throw new RuntimeException('VIP upgrade image could not be read.');
        }

        $srcWidth = imagesx($src);
        $srcHeight = imagesy($src);
        $width = min(self::WIDTH, $srcWidth);
        $height = (int) round($srcHeight * ($width / $srcWidth));

        $canvas = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopyresampled($canvas, $src, 0, 0, 0, 0, $width, $height, $srcWidth, $srcHeight);

        ob_start();
        imagejpeg($canvas, null, self::QUALITY);
        $bytes = (string) ob_get_clean();

        imagedestroy($src);
        imagedestroy($canvas);

        return $bytes;
    }
}
