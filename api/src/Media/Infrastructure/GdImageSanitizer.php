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
 *
 * Mémoire : l'API tourne sous FrankenPHP en ZTS, plusieurs requêtes décodent en même temps dans un
 * seul processus. memory_limit global reste bas (256M) ; seul le réencodage le relève, une image à la
 * fois (verrou exclusif), et le rétablit quoi qu'il arrive.
 */
final readonly class GdImageSanitizer implements ImageSanitizer
{
    public const int JPEG_QUALITY = 85;
    public const int WEBP_QUALITY = 85;

    public function __construct(
        private string $lockFile,
        private string $memoryLimit = '512M',
    ) {}

    #[\Override]
    public function sanitize(string $path, string $mimeType): SanitizedImage
    {
        $lock = $this->acquireLock();
        $previousLimit = ini_get('memory_limit');
        $raised = $this->needsRaise($previousLimit);
        if ($raised) {
            ini_set('memory_limit', $this->memoryLimit);
        }

        try {
            return $this->reencode($path, $mimeType);
        } finally {
            if ($raised) {
                ini_set('memory_limit', $previousLimit);
            }
            flock($lock, \LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Relever seulement : une limite déjà plus haute, ou absente (-1, en CLI et dans les workers),
     * n'est jamais abaissée.
     */
    private function needsRaise(string $current): bool
    {
        $currentBytes = ini_parse_quantity($current);

        return -1 !== $currentBytes && $currentBytes < ini_parse_quantity($this->memoryLimit);
    }

    /** @return resource */
    private function acquireLock()
    {
        $directory = \dirname($this->lockFile);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Dossier de verrou impossible à créer.');
        }
        $lock = fopen($this->lockFile, 'c');
        if (false === $lock) {
            throw new \RuntimeException('Verrou de réencodage impossible à prendre.');
        }
        if (!flock($lock, \LOCK_EX)) {
            fclose($lock);

            throw new \RuntimeException('Verrou de réencodage impossible à prendre.');
        }

        return $lock;
    }

    private function reencode(string $path, string $mimeType): SanitizedImage
    {
        $decoded = match ($mimeType) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };
        if (!$decoded instanceof \GdImage) {
            throw InvalidUpload::unsupportedFormat();
        }
        $image = $decoded;
        if ('image/jpeg' === $mimeType) {
            $rotated = $this->applyExifOrientation($decoded, $path);
            if ($rotated !== $decoded) {
                imagedestroy($decoded);
            }
            $image = $rotated;
        }

        try {
            return new SanitizedImage($this->encode($image, $mimeType), imagesx($image), imagesy($image));
        } finally {
            imagedestroy($image);
        }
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
