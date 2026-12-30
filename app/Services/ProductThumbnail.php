<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ProductThumbnail
{
    public static function path(string $source): string
    {
        return 'product-thumbnails/'.hash('sha256', $source).'.webp';
    }

    public function generate(string $source): bool
    {
        $disk = Storage::disk('local');
        $target = self::path($source);
        if ($disk->exists($target)) {
            return false;
        }

        $file = $disk->path($source);
        [$width, $height, $type] = getimagesize($file);
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        // Reserve space for the decoder, truecolor pixels and encoder on shared hosting.
        if (!$height || !$width || $width * $height > 32000000 ||
            ($limit > 0 && memory_get_usage(true) + $width * $height * 8 + 16777216 > $limit)) {
            throw new RuntimeException('Dimensi foto melebihi kapasitas GD.');
        }

        $image = match ($type) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($file),
            IMAGETYPE_PNG => imagecreatefrompng($file),
            IMAGETYPE_WEBP => imagecreatefromwebp($file),
            default => throw new RuntimeException('Format foto tidak didukung.'),
        };
        $scale = min(1, 400 / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        $thumb = imagecreatetruecolor($w, $h);
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
        imagecopyresampled($thumb, $image, 0, 0, 0, 0, $w, $h, $width, $height);
        unset($image);

        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($file)['Orientation'] ?? 1);
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imageflip($thumb, IMG_FLIP_HORIZONTAL);
            }
            $angle = match ($orientation) {
                3, 4 => 180, 5, 8 => 90, 6, 7 => -90, default => 0,
            };
            if ($angle) {
                $thumb = imagerotate($thumb, $angle, 0);
            }
        }

        $temp = $target.'.'.bin2hex(random_bytes(8)).'.tmp';
        $disk->makeDirectory(dirname($target));
        $output = $disk->path($temp);
        try {
            foreach ([86, 78, 70, 62] as $quality) {
                if (!imagewebp($thumb, $output, $quality)) {
                    throw new RuntimeException('Gagal mengonversi WebP.');
                }
                clearstatcache(true, $output);
                if (filesize($output) <= 100 * 1024) {
                    break;
                }
            }
            if (!getimagesize($output) || !$disk->move($temp, $target)) {
                throw new RuntimeException('Gagal menyimpan thumbnail.');
            }
        } finally {
            $disk->delete($temp);
        }

        return true;
    }
}
