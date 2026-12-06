<?php

namespace Modules\Order\Services\WhatsApp;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Product\Models\Product;
use RuntimeException;
use Throwable;

/**
 * Sends the menu as photo sheets: 3 items per row, 9 items per picture, each tile showing the product
 * photo, its menu number, name and price. Customers add items by typing the numbers, as in the text menu.
 */
class WhatsAppProductPhotos
{
    /** Items per sheet picture (3 columns x 3 rows). */
    private const PER_SHEET = 9;

    private const COLUMNS = 3;

    private const TILE_W = 240;

    private const PHOTO_H = 160;

    private const LABEL_H = 58;

    private const GAP = 12;

    private const PAD = 12;

    /** Stop after this many failed sends in one run, so a broken connection does not spam retries. */
    private const MAX_FAILURES = 3;

    /** Pause between sheets so WhatsApp does not see a burst. */
    private const PAUSE_MICROSECONDS = 2_000_000;

    /**
     * @param  list<array{product_id: int, name: string, price: float}>  $items  Same 1-based numbering as the text menu.
     * @param  int|null  $limit  Send at most this many sheets (used for test runs).
     * @return int Number of sheets sent.
     */
    public static function send(int $branchId, string $phone, array $items, ?int $limit = null): int
    {
        if ($items === []) {
            return 0;
        }

        try {
            $thumbs = DB::table('model_files as mf')
                ->join('media as m', 'm.id', '=', 'mf.media_id')
                ->where('mf.model_type', Product::class)
                ->where('mf.zone', 'thumbnail')
                ->whereIn('mf.model_id', array_column($items, 'product_id'))
                ->orderBy('mf.id')
                ->get(['mf.model_id', 'm.path', 'm.disk'])
                ->keyBy('model_id');

            $base = rtrim((string) setting('services.notifications.whatsapp.evolution.base_url', ''), '/');
            $key = (string) setting('services.notifications.whatsapp.evolution.api_key', '');
            $instance = (string) DB::table('branches')->where('id', $branchId)->value('whatsapp_instance_name');

            $sent = 0;
            $failures = 0;
            foreach (array_chunk($items, self::PER_SHEET, true) as $chunk) {
                if ($limit !== null && $sent >= $limit) {
                    break;
                }
                if ($failures >= self::MAX_FAILURES) {
                    break;
                }

                $tiles = [];
                foreach ($chunk as $index => $item) {
                    $thumb = $thumbs[$item['product_id']] ?? null;
                    $tiles[] = [
                        'number' => $index + 1,
                        'name' => $item['name'],
                        'price' => $item['price'],
                        'image' => $thumb ? self::thumbBytes($thumb->disk ?: 'public', $thumb->path) : null,
                    ];
                }

                $first = $tiles[0]['number'];
                $last = $tiles[count($tiles) - 1]['number'];

                $response = Http::withHeaders(['apikey' => $key])->acceptJson()->timeout(60)
                    ->post($base.'/message/sendMedia/'.rawurlencode($instance), [
                        'number' => $phone,
                        'mediatype' => 'image',
                        'mimetype' => 'image/jpeg',
                        'caption' => "Items {$first}-{$last}\nReply with the numbers to add, e.g. 1x2, 3, then \"confirm\".",
                        'fileName' => "menu-{$first}-{$last}.jpg",
                        'media' => base64_encode(self::sheet($tiles)),
                    ]);

                if ($response->failed()) {
                    $failures++;
                    Log::warning('WhatsApp menu photo sheet send failed.', [
                        'branch_id' => $branchId,
                        'items' => "{$first}-{$last}",
                        'status' => $response->status(),
                    ]);

                    continue;
                }

                $sent++;
                usleep(self::PAUSE_MICROSECONDS);
            }

            return $sent;
        } catch (Throwable $e) {
            Log::warning('WhatsApp menu photo sheets failed.', ['branch_id' => $branchId, 'error' => $e->getMessage()]);

            return 0;
        }
    }

    private static function thumbBytes(string $disk, string $path): ?string
    {
        try {
            return Storage::disk($disk)->exists($path) ? Storage::disk($disk)->get($path) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Builds one JPEG sheet: a grid of tiles, COLUMNS wide. Missing photos get a grey placeholder.
     *
     * @param  list<array{number: int, name: string, price: float, image: ?string}>  $tiles
     */
    private static function sheet(array $tiles): string
    {
        $rows = (int) ceil(count($tiles) / self::COLUMNS);
        $tileH = self::PHOTO_H + self::LABEL_H;
        $width = self::PAD * 2 + self::COLUMNS * self::TILE_W + (self::COLUMNS - 1) * self::GAP;
        $height = self::PAD * 2 + $rows * $tileH + ($rows - 1) * self::GAP;

        $img = imagecreatetruecolor($width, $height);
        imagefilledrectangle($img, 0, 0, $width, $height, imagecolorallocate($img, 255, 255, 255));

        $bg = imagecolorallocate($img, 250, 247, 242);
        $border = imagecolorallocate($img, 220, 214, 200);
        $ink = imagecolorallocate($img, 30, 30, 30);
        $green = imagecolorallocate($img, 18, 110, 60);
        $bold = self::fontPath(true);

        foreach ($tiles as $i => $tile) {
            $x = self::PAD + ($i % self::COLUMNS) * (self::TILE_W + self::GAP);
            $y = self::PAD + intdiv($i, self::COLUMNS) * ($tileH + self::GAP);

            imagefilledrectangle($img, $x, $y, $x + self::TILE_W - 1, $y + $tileH - 1, $bg);
            imagerectangle($img, $x, $y, $x + self::TILE_W - 1, $y + $tileH - 1, $border);
            self::paintPhoto($img, $tile['image'], $x, $y, self::TILE_W, self::PHOTO_H);

            $labelY = $y + self::PHOTO_H;
            $title = $tile['number'].'. '.$tile['name'];
            imagettftext($img, 15, 0, $x + 10, $labelY + 26, $ink, $bold, self::clip($title, 15, $bold, self::TILE_W - 20));
            imagettftext($img, 14, 0, $x + 10, $labelY + 49, $green, $bold, 'Rs '.number_format($tile['price'], 0));
        }

        ob_start();
        imagejpeg($img, null, 78);
        $jpeg = (string) ob_get_clean();
        imagedestroy($img);

        return $jpeg;
    }

    /** Fills the box with the photo, cropped to fill it. Missing or unreadable photos get a grey box. */
    private static function paintPhoto($img, ?string $bytes, int $x, int $y, int $w, int $h): void
    {
        $src = $bytes !== null ? @imagecreatefromstring($bytes) : false;
        if ($src === false) {
            imagefilledrectangle($img, $x, $y, $x + $w - 1, $y + $h - 1, imagecolorallocate($img, 228, 228, 228));

            return;
        }

        $sw = imagesx($src);
        $sh = imagesy($src);
        $scale = max($w / $sw, $h / $sh);
        $cropW = $w / $scale;
        $cropH = $h / $scale;

        imagecopyresampled(
            $img, $src, $x, $y,
            (int) round(($sw - $cropW) / 2), (int) round(($sh - $cropH) / 2),
            $w, $h, (int) round($cropW), (int) round($cropH)
        );
        imagedestroy($src);
    }

    private static function clip(string $text, int $size, string $font, int $maxWidth): string
    {
        $width = static fn (string $s): int => imagettfbbox($size, 0, $font, $s)[2] - imagettfbbox($size, 0, $font, $s)[0];
        if ($width($text) <= $maxWidth) {
            return $text;
        }

        $cut = $text;
        while (mb_strlen($cut) > 1 && $width($cut.'...') > $maxWidth) {
            $cut = mb_substr($cut, 0, -1);
        }

        return rtrim($cut).'...';
    }

    private static function fontPath(bool $bold): string
    {
        // Arial on Windows; Liberation Sans (metric-compatible with Arial) on Linux servers.
        $candidates = $bold
            ? ['C:/Windows/Fonts/arialbd.ttf', '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf']
            : ['C:/Windows/Fonts/arial.ttf', '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        throw new RuntimeException('No font found for menu photo sheets; tried: '.implode(', ', $candidates));
    }
}
