<?php

declare(strict_types=1);

namespace App\Media\Infrastructure;

use App\Media\Domain\Media;
use App\Media\Domain\MediaRepository;
use App\Shared\Application\MediaCatalog;

/**
 * Implémente le port des contenus avec le dépôt des médias.
 */
final readonly class MediaCatalogAdapter implements MediaCatalog
{
    private const string PUBLIC_PREFIX = '/media/';

    public function __construct(private MediaRepository $repository) {}

    #[\Override]
    public function exists(string $mediaId): bool
    {
        return $this->repository->find($mediaId) instanceof Media;
    }

    #[\Override]
    public function publicUrl(string $mediaId): ?string
    {
        return $this->repository->find($mediaId)?->publicUrl();
    }

    #[\Override]
    public function existsAtPublicUrl(string $url): bool
    {
        if (!str_starts_with($url, self::PUBLIC_PREFIX)) {
            return false;
        }
        $file = substr($url, \strlen(self::PUBLIC_PREFIX));

        return null !== Media::mimeTypeOfFile($file) && $this->repository->findByFile($file) instanceof Media;
    }
}
