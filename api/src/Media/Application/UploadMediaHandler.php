<?php

declare(strict_types=1);

namespace App\Media\Application;

use App\Media\Domain\Media;
use App\Media\Domain\MediaRepository;
use App\Media\Domain\MediaStorage;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\UuidV7;
use Psr\Clock\ClockInterface;

/**
 * Contrôle le contenu réel du fichier avant toute écriture sur le disque : le
 * type client et le nom du fichier ne servent à rien. L'image est ensuite
 * réencodée sans ses métadonnées (EXIF, GPS…) : seul ce réencodage est stocké,
 * et le nom du fichier est l'empreinte de ce qui est servi.
 */
final readonly class UploadMediaHandler
{
    public const int MAX_BYTES = 5 * 1024 * 1024;

    /** Au-delà, l'image pèse trop en mémoire une fois décodée (bombe de décompression). */
    public const int MAX_PIXELS_PER_SIDE = 8000;

    /** Plafond de la surface décodée (40 mégapixels), contrôlé sur l'en-tête avant tout décodage. */
    public const int MAX_PIXELS = 40_000_000;

    public function __construct(
        private MediaRepository $repository,
        private MediaStorage $storage,
        private ImageSanitizer $sanitizer,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws InvalidUpload
     */
    public function __invoke(UploadMedia $command): UploadedMedia
    {
        $path = $command->path;
        $bytes = is_file($path) ? filesize($path) : false;
        if (false === $bytes) {
            throw InvalidUpload::unsupportedFormat();
        }
        if ($bytes > self::MAX_BYTES) {
            throw InvalidUpload::tooLarge();
        }

        $mimeType = $this->inspect($path);
        $extension = Media::extensionFor($mimeType) ?? throw InvalidUpload::unsupportedFormat();

        $image = $this->sanitizer->sanitize($path, $mimeType);
        $sha256 = hash('sha256', $image->bytes);

        $existing = $this->repository->findBySha256($sha256);
        if ($existing instanceof Media) {
            return UploadedMedia::from($existing, false);
        }

        $now = $this->clock->now();
        $media = Media::upload(UuidV7::generate($now), $sha256, $extension, $mimeType, $image->width, $image->height, \strlen($image->bytes), $command->actor, $now);

        // Fichier d'abord : un échec de la base laisse au pire un fichier orphelin, jamais une ligne sans image.
        $this->storage->store($media->file(), $image->bytes);
        $this->repository->save($media);
        $this->events->publish(...$media->pullEvents());

        return UploadedMedia::from($media, true);
    }

    /**
     * @return string type MIME détecté
     *
     * @throws InvalidUpload
     */
    private function inspect(string $path): string
    {
        $finfo = new \finfo(\FILEINFO_MIME_TYPE);
        $detected = $finfo->file($path);
        $size = @getimagesize($path);
        if (false === $detected || false === $size || $size['mime'] !== $detected) {
            throw InvalidUpload::unsupportedFormat();
        }
        [$width, $height] = $size;
        if ($width < 1 || $height < 1 || $width > self::MAX_PIXELS_PER_SIDE || $height > self::MAX_PIXELS_PER_SIDE) {
            throw InvalidUpload::unsupportedFormat();
        }
        if ($width * $height > self::MAX_PIXELS) {
            throw InvalidUpload::unsupportedFormat();
        }

        return $detected;
    }
}
