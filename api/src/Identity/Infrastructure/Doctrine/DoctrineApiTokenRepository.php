<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Doctrine;

use App\Identity\Domain\ApiToken;
use App\Identity\Domain\ApiTokenRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineApiTokenRepository implements ApiTokenRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    #[\Override]
    public function ofHash(string $tokenHash): ?ApiToken
    {
        return $this->entityManager->getRepository(ApiToken::class)->findOneBy(['tokenHash' => $tokenHash]);
    }

    #[\Override]
    public function ofId(string $id): ?ApiToken
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        return $this->entityManager->find(ApiToken::class, $id);
    }

    #[\Override]
    public function save(ApiToken $token): void
    {
        $this->entityManager->persist($token);
        $this->entityManager->flush();
    }

    #[\Override]
    public function deleteExpired(\DateTimeImmutable $now): int
    {
        $deleted = $this->entityManager->createQueryBuilder()
            ->delete(ApiToken::class, 't')
            ->where('t.expiresAt <= :now')
            ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->execute();

        return \is_int($deleted) ? $deleted : 0;
    }
}
