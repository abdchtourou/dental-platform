<?php

namespace App\Services\App;

use App\Support\AppError;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Task photos are shown publicly to patients, so they are never stored as uploaded:
 * each one is decoded and re-encoded with GD. The new file contains only pixels: no
 * EXIF block (GPS position, phone model, date), no comments, nothing hidden after the
 * image data. The longest side is capped (config tasks.images.max_side_px).
 */
class TaskImageProcessor
{
    /** @return array{contents: string, extension: string} */
    public function process(UploadedFile $file): array
    {
        $extension = config('tasks.images.allowed_mimes')[$file->getMimeType()] ?? null;
        $bytes = $file->get();
        $info = $bytes === false || $extension === null ? false : @getimagesizefromstring($bytes);

        if ($info === false) {
            throw AppError::make('invalid_image', 422, 'images');
        }
        if ($info[0] * $info[1] > config('tasks.images.max_source_pixels')) {
            throw AppError::make('image_too_large', 422, 'images');
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw AppError::make('invalid_image', 422, 'images');
        }

        // (GD images are freed automatically; imagedestroy() is deprecated in PHP 8.5.)
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        if ($extension === 'jpg') {
            $image = $this->applyExifOrientation($image, $bytes);
        }
        $image = $this->limitSize($image);

        return ['contents' => $this->encode($image, $extension), 'extension' => $extension];
    }

    /** Stores a processed image under a random UUID name; returns its path on the disk. */
    public function store(array $processed): string
    {
        $path = 'tasks/'.Str::uuid().'.'.$processed['extension'];
        Storage::disk(config('tasks.images.disk'))->put($path, $processed['contents']);

        return $path;
    }

    public function delete(array $paths): void
    {
        if ($paths) {
            Storage::disk(config('tasks.images.disk'))->delete($paths);
        }
    }

    /** Phones store "rotate me" in EXIF; the metadata is dropped, so turn the pixels first. */
    private function applyExifOrientation(\GdImage $image, string $bytes): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);
        if ($rotated === false) {
            return $image;
        }
        return $rotated;
    }

    private function limitSize(\GdImage $image): \GdImage
    {
        $max = (int) config('tasks.images.max_side_px');
        $w = imagesx($image);
        $h = imagesy($image);
        if (max($w, $h) <= $max) {
            return $image;
        }

        $ratio = $max / max($w, $h);
        $nw = max(1, (int) round($w * $ratio));
        $nh = max(1, (int) round($h * $ratio));

        $resized = imagecreatetruecolor($nw, $nh);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $resized;
    }

    private function encode(\GdImage $image, string $extension): string
    {
        $quality = (int) config('tasks.images.quality');
        ob_start();
        match ($extension) {
            'jpg' => imagejpeg($image, null, $quality),
            'png' => (function () use ($image) {
                imagesavealpha($image, true);
                imagepng($image, null, 6);
            })(),
            'webp' => imagewebp($image, null, $quality),
        };

        return (string) ob_get_clean();
    }
}
