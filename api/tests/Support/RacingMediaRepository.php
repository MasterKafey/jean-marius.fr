<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Media\Domain\Media;
use App\Media\Domain\MediaRepository;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Double de test (décore le dépôt des médias, voir config/services_test.yaml) qui rejoue une
 * course : $beforeSave s'exécute entre la recherche par empreinte et l'insertion, comme le
 * ferait une seconde requête qui enregistre le même fichier à cet instant.
 */
final class RacingMediaRepository implements MediaRepository
{
    public static ?\Closure $beforeSave = null;

    public function __construct(#[AutowireDecorated] private readonly MediaRepository $inner) {}

    #[\Override]
    public function get(string $id): Media
    {
        return $this->inner->get($id);
    }

    #[\Override]
    public function find(string $id): ?Media
    {
        return $this->inner->find($id);
    }

    #[\Override]
    public function findBySha256(string $sha256): ?Media
    {
        return $this->inner->findBySha256($sha256);
    }

    #[\Override]
    public function findByFile(string $file): ?Media
    {
        return $this->inner->findByFile($file);
    }

    #[\Override]
    public function save(Media $media): void
    {
        if (self::$beforeSave instanceof \Closure) {
            (self::$beforeSave)($media);
        }
        $this->inner->save($media);
    }
}
