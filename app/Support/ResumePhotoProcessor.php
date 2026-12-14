<?php

namespace App\Support;

use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Prelucrează fotografia din CV doar cu GD (merge și pe shared hosting):
 * rotire după orientarea EXIF, redimensionare și recodare JPEG. Recodarea elimină toate
 * metadatele (EXIF, GPS, IPTC). Fișierul ajunge pe discul privat, cu nume aleator.
 */
class ResumePhotoProcessor
{
    /** Protecție împotriva imaginilor uriașe (decompression bomb). */
    private const MAX_PIXELS = 40_000_000;

    public function store(string $sourcePath): string
    {
        $info = @getimagesize($sourcePath);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new InvalidArgumentException('Unsupported image.');
        }

        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new InvalidArgumentException('Image is too large.');
        }

        $image = @imagecreatefromstring((string) file_get_contents($sourcePath));

        if (! $image instanceof GdImage) {
            throw new InvalidArgumentException('Unreadable image.');
        }

        if ($info[2] === IMAGETYPE_JPEG) {
            $image = $this->orient($image, $sourcePath);
        }

        $image = $this->resize($image, (int) config('resumes.photo.max_side', 600));
        $jpeg = $this->encode($image, (int) config('resumes.photo.quality', 85));

        $path = 'resume-photos/'.Str::random(40).'.jpg';
        Storage::disk('local')->put($path, $jpeg);

        return $path;
    }

    private function orient(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function resize(GdImage $image, int $maxSide): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        // Fundal alb pentru PNG/WebP cu transparență (JPEG nu are canal alfa).
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $canvas;
    }

    private function encode(GdImage $image, int $quality): string
    {
        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }
}
