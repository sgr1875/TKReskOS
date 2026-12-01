<?php

namespace Modules\Order\Services\WhatsApp;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Draws the takeaway menu as a two-column PNG card and sends it to the customer. Items read down the
 * left column, then down the right, and the item numbers match the numbered text menu, so customers
 * can order from the picture with the same "1x2, 3" messages.
 */
class WhatsAppMenuCard
{
    private const WIDTH = 1000;

    private const HEADER = 120;

    private const GAP = 24;

    private const ROW = 64;

    private const NAME_SIZE = 19;

    /**
     * @param  list<array{product_id: int, name: string, price: float}>  $items
     * @param  array<string, string>|null  $theme  Colours from WhatsAppMenuTheme::for(); defaults when null.
     */
    public static function png(string $branchName, array $items, ?array $theme = null): string
    {
        $theme ??= collect(WhatsAppMenuTheme::DEFINITIONS)->map(fn ($def) => $def[1])->all();
        $count = count($items);
        $perColumn = max(1, (int) ceil($count / 2));
        $colWidth = (int) ((self::WIDTH - 3 * self::GAP) / 2);
        $height = 150 + $perColumn * self::ROW + 90;

        $img = imagecreatetruecolor(self::WIDTH, $height);
        $white = self::colour($img, [255, 255, 255]);
        $green = self::colour($img, self::hex($theme['header']));
        $saffron = self::colour($img, self::hex($theme['accent']));
        $ink = self::colour($img, self::hex($theme['ink']));
        $muted = self::colour($img, self::hex($theme['muted']));
        $line = self::colour($img, self::hex($theme['divider']));
        $soft = self::colour($img, self::hex($theme['zebra']));
        $paleGreen = self::colour($img, self::hex($theme['subtitle']));
        $titleText = self::colour($img, self::hex($theme['title']));
        $badgeText = self::colour($img, self::hex($theme['badge_text']));
        $price = self::colour($img, self::hex($theme['price']));

        imagefilledrectangle($img, 0, 0, self::WIDTH, $height, $white);
        imagefilledrectangle($img, 0, 0, self::WIDTH, self::HEADER, $green);
        imagefilledrectangle($img, 0, self::HEADER, self::WIDTH, self::HEADER + 8, $saffron);

        $font = self::font();
        $bold = self::font(true);
        imagettftext($img, 36, 0, 40, 72, $titleText, $bold, self::clip($branchName, 36, $bold, self::WIDTH - 80));
        imagettftext($img, 18, 0, 40, 104, $paleGreen, $font, 'Menu - reply with the numbers, e.g. 1x2, 3');

        $nameWidth = $colWidth - 60 - 110;
        foreach ($items as $i => $item) {
            // Left column first, then right, so the numbers read in order.
            $column = $i < $perColumn ? 0 : 1;
            $row = $column === 0 ? $i : $i - $perColumn;
            $x = self::GAP + $column * ($colWidth + self::GAP);
            $y = self::HEADER + 22 + $row * self::ROW;
            $mid = $y + (int) (self::ROW / 2);

            if ($row % 2 === 0) {
                imagefilledrectangle($img, $x, $y, $x + $colWidth, $y + self::ROW - 6, $soft);
            }

            imagefilledellipse($img, $x + 30, $mid - 3, 36, 36, $saffron);
            $num = (string) ($i + 1);
            $box = imagettfbbox(16, 0, $bold, $num);
            imagettftext($img, 16, 0, (int) ($x + 30 - ($box[2] - $box[0]) / 2), $mid + 3, $badgeText, $bold, $num);

            imagettftext($img, self::NAME_SIZE, 0, $x + 60, $mid + 7, $ink, $font, self::clip($item['name'], self::NAME_SIZE, $font, $nameWidth));

            $priceText = 'Rs '.number_format($item['price'], 0);
            $pw = imagettfbbox(self::NAME_SIZE, 0, $bold, $priceText);
            imagettftext($img, self::NAME_SIZE, 0, (int) ($x + $colWidth - 14 - ($pw[2] - $pw[0])), $mid + 7, $price, $bold, $priceText);

            imageline($img, $x + 60, $y + self::ROW - 6, $x + $colWidth - 14, $y + self::ROW - 6, $line);
        }

        imagettftext($img, 16, 0, 40, $height - 36, $muted, $font, 'Reply "confirm" when your order is ready.');

        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    /**
     * Sends the card with the branch's caption. Returns false when it was not sent, so the caller can
     * send the text menu instead. Failures are logged and never block the text menu.
     *
     * @param  list<array{product_id: int, name: string, price: float}>  $items
     */
    public static function send(int $branchId, string $phone, array $items): bool
    {
        if ($items === []) {
            return false;
        }

        try {
            $branch = (string) DB::table('branches')->where('id', $branchId)->value('name');
            $decoded = json_decode($branch, true);
            $branchName = is_array($decoded) ? (string) ($decoded['en'] ?? reset($decoded) ?: 'Menu') : ($branch ?: 'Menu');

            $base = rtrim((string) setting('services.notifications.whatsapp.evolution.base_url', ''), '/');
            $key = (string) setting('services.notifications.whatsapp.evolution.api_key', '');
            $instance = (string) DB::table('branches')->where('id', $branchId)->value('whatsapp_instance_name');

            $response = Http::withHeaders(['apikey' => $key])->acceptJson()->timeout(60)
                ->post($base.'/message/sendMedia/'.rawurlencode($instance), [
                    'number' => $phone,
                    'mediatype' => 'image',
                    'mimetype' => 'image/png',
                    'caption' => WhatsAppTemplates::render($branchId, 'menu_card'),
                    'fileName' => 'menu.png',
                    'media' => base64_encode(self::png($branchName, $items, WhatsAppMenuTheme::for($branchId))),
                ]);

            if ($response->failed()) {
                Log::warning('WhatsApp menu card send failed.', ['branch_id' => $branchId, 'status' => $response->status()]);

                return false;
            }

            return true;
        } catch (Throwable $e) {
            Log::warning('WhatsApp menu card failed.', ['branch_id' => $branchId, 'error' => $e->getMessage()]);

            return false;
        }
    }

    private static function font(bool $bold = false): string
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

        throw new RuntimeException('No menu card font found; tried: '.implode(', ', $candidates));
    }

    private static function colour($img, array $rgb): int
    {
        return imagecolorallocate($img, $rgb[0], $rgb[1], $rgb[2]);
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function hex(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** Shortens text at a word boundary with an ellipsis so it fits within the given pixel width. */
    private static function clip(string $text, int $size, string $font, int $maxWidth): string
    {
        $text = trim($text);
        $width = static fn (string $s): int => imagettfbbox($size, 0, $font, $s)[2] - imagettfbbox($size, 0, $font, $s)[0];
        if ($width($text) <= $maxWidth) {
            return $text;
        }

        $cut = $text;
        while ($cut !== '' && $width($cut.'...') > $maxWidth) {
            $cut = rtrim(mb_substr($cut, 0, -1));
        }
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace > 0) {
            $cut = rtrim(mb_substr($cut, 0, $lastSpace));
        }

        return $cut.'...';
    }
}
