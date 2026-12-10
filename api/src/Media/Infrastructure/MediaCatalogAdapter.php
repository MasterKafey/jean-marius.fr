<?php

declare(strict_types=1);

namespace App\Media\Infrastructure;

use App\Blog\Application\MediaCatalog;
use App\Media\Domain\Media;
use App\Media\Domain\MediaRepository;

/**
 * Implémente le port du blog avec le dépôt des médias.
 */
final readonly class MediaCatalogAdapter implements MediaCatalog
{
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
}
