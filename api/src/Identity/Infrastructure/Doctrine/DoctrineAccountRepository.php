<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Doctrine;

use App\Identity\Application\IdentityError;
use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineAccountRepository implements AccountRepository
{
    /** Nom défini dans mapping/Account.orm.xml et la migration. */
    private const string EMAIL_UNIQUE_CONSTRAINT = 'uniq_accounts_email';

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

    /**
     * @throws IdentityError si l'adresse est déjà prise : CreateAccount vérifie
     *                       l'unicité avant, mais une création concurrente peut
     *                       s'intercaler ; la contrainte unique tranche
     */
    #[\Override]
    public function save(Account $account): void
    {
        $this->entityManager->persist($account);
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            if (!str_contains($e->getMessage(), self::EMAIL_UNIQUE_CONSTRAINT)) {
                throw $e;
            }

            throw IdentityError::emailAlreadyUsed($account->email());
        }
    }
}
