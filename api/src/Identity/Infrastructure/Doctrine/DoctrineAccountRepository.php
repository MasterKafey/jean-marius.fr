<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Doctrine;

use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineAccountRepository implements AccountRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    #[\Override]
    public function ofEmail(string $email): ?Account
    {
        return $this->entityManager->getRepository(Account::class)->findOneBy(['email' => $email]);
    }

    #[\Override]
    public function ofId(string $id): ?Account
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        return $this->entityManager->find(Account::class, $id);
    }

    #[\Override]
    public function save(Account $account): void
    {
        $this->entityManager->persist($account);
        $this->entityManager->flush();
    }
}
