<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity\Doctrine;

use App\Identity\Application\IdentityError;
use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use App\Shared\Domain\ActorRole;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineAccountRepositoryTest extends KernelTestCase
{
    /**
     * Simule la course entre la vérification d'unicité de CreateAccount et
     * l'insertion : une ligne de même e-mail est insérée entre les deux. La
     * violation de contrainte unique devient l'erreur métier attendue.
     */
    public function testSavingADuplicateEmailRaisesEmailAlreadyUsed(): void
    {
        self::bootKernel();
        $email = \sprintf('race-%s@example.test', bin2hex(random_bytes(6)));
        $now = new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'));
        $concurrent = Account::register($email, 'hash', ActorRole::Owner, $now);
        self::getContainer()->get(Connection::class)->insert('accounts', [
            'id' => $concurrent->id(),
            'email' => $concurrent->email(),
            'password_hash' => 'hash',
            'role' => 'owner',
            'created_at' => '2026-12-10 12:00:00+00',
        ]);

        $this->expectException(IdentityError::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('Un compte existe déjà pour l\'adresse "%s".', $email));

        self::getContainer()->get(AccountRepository::class)->save(Account::register($email, 'hash', ActorRole::Agent, $now));
    }
}
