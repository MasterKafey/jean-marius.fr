<?php

declare(strict_types=1);

namespace App\Media\Infrastructure\Doctrine;

use App\Media\Domain\Media;
use App\Media\Domain\MediaNotFound;
use App\Media\Domain\MediaRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineMediaRepository implements MediaRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    #[\Override]
    public function get(string $id): Media
    {
        return $this->find($id) ?? throw MediaNotFound::withId($id);
    }

    #[\Override]
    public function find(string $id): ?Media
    {
        // Une colonne UUID refuse toute autre chaîne (SQLSTATE 22P02) : un id invalide n'existe simplement pas.
        if (1 !== preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/Di', $id)) {
            return null;
        }

        return $this->entityManager->find(Media::class, $id);
    }

    #[\Override]
    public function findBySha256(string $sha256): ?Media
    {
        return $this->entityManager->getRepository(Media::class)->findOneBy(['sha256' => $sha256]);
    }

    #[\Override]
    public function findByFile(string $file): ?Media
    {
        return $this->entityManager->getRepository(Media::class)->findOneBy(['file' => $file]);
    }

    #[\Override]
    public function save(Media $media): void
    {
        $this->entityManager->persist($media);
        $this->entityManager->flush();
    }
}
