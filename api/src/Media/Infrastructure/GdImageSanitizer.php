<?php

declare(strict_types=1);

namespace App\Media\Infrastructure;

use App\Media\Application\ImageSanitizer;
use App\Media\Application\InvalidUpload;
use App\Media\Application\SanitizedImage;

/**
 * Réencodage par GD : seuls les pixels survivent. JPEG en qualité 85, PNG sans
 * perte avec transparence, WebP en qualité 85 avec transparence. Le profil de
 * couleur ICC d'un JPEG est perdu lui aussi (les pixels sont gardés tels quels).
 */
final readonly class GdImageSanitizer implements ImageSanitizer
{
    public const int JPEG_QUALITY = 85;
    public const int WEBP_QUALITY = 85;

    #[\Override]
    public function sanitize(string $path, string $mimeType): SanitizedImage
    {
        $image = match ($mimeType) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };
        if (!$image instanceof \GdImage) {
            throw InvalidUpload::unsupportedFormat();
        }
        if ('image/jpeg' === $mimeType) {
            $image = $this->applyExifOrientation($image, $path);
        }

        return new SanitizedImage($this->encode($image, $mimeType), imagesx($image), imagesy($image));
    }

    private function encode(\GdImage $image, string $mimeType): string
    {
        $stream = fopen('php://memory', 'w+b');
        if (false === $stream) {
            throw new \RuntimeException('Flux mémoire impossible à ouvrir.');
        }

        try {
            // Transparence gardée telle quelle (PNG, WebP) ; sans effet pour un JPEG.
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $written = match ($mimeType) {
                'image/jpeg' => imagejpeg($image, $stream, self::JPEG_QUALITY),
                'image/png' => imagepng($image, $stream),
                default => imagewebp($image, $stream, self::WEBP_QUALITY),
            };
            rewind($stream);
            $bytes = stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
        if (!$written || false === $bytes || '' === $bytes) {
            throw new \RuntimeException(\sprintf('Réencodage impossible (%s).', $mimeType));
        }

        return $bytes;
    }

    /**
     * Les téléphones enregistrent la photo dans le sens du capteur et indiquent la rotation dans
     * l'EXIF. L'EXIF disparaît au réencodage : la rotation est donc appliquée aux pixels avant.
     */
    private function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        $exif = @exif_read_data($path);
        $orientation = \is_array($exif) && \is_int($exif['Orientation'] ?? null) ? $exif['Orientation'] : 1;

        // imagerotate tourne dans le sens inverse des aiguilles d'une montre.
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, 270, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };
        if (false === $rotated) {
            throw new \RuntimeException('Rotation de l\'image impossible.');
        }
        $flip = match ($orientation) {
            2, 5, 7 => \IMG_FLIP_HORIZONTAL,
            4 => \IMG_FLIP_VERTICAL,
            default => null,
        };
        if (null !== $flip) {
            imageflip($rotated, $flip);
        }

        return $rotated;
    }
}
