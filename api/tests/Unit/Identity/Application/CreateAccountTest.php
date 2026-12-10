<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\CreateAccount;
use App\Identity\Application\IdentityError;
use App\Identity\Domain\Account;
use App\Shared\Domain\ActorRole;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class CreateAccountTest extends TestCase
{
    private InMemoryAccounts $accounts;
    private CreateAccount $createAccount;

    protected function setUp(): void
    {
        $this->accounts = new InMemoryAccounts();
        $this->createAccount = new CreateAccount($this->accounts, new RecordingHasher(), new MockClock('2026-12-10 12:00:00'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function tooShortPasswords(): iterable
    {
        yield 'empty' => [''];
        yield '15 ASCII characters' => [str_repeat('a', 15)];
        // 30 octets mais 15 caractères : la longueur se compte en caractères.
        yield '15 multibyte characters' => [str_repeat('é', 15)];
    }

    #[DataProvider('tooShortPasswords')]
    public function testRefusesPasswordsShorterThan16Characters(string $password): void
    {
        try {
            ($this->createAccount)('jean@example.test', $password, ActorRole::Owner);
            self::fail('IdentityError expected');
        } catch (IdentityError $e) {
            self::assertSame('Le mot de passe doit contenir au moins 16 caractères.', $e->getMessage());
        }

        self::assertNull($this->accounts->account);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function longEnoughPasswords(): iterable
    {
        yield '16 ASCII characters' => [str_repeat('a', 16)];
        yield '16 multibyte characters' => [str_repeat('é', 16)];
    }

    #[DataProvider('longEnoughPasswords')]
    public function testAccepts16CharacterPasswords(string $password): void
    {
        $id = ($this->createAccount)(' Jean@Example.test ', $password, ActorRole::Agent);

        $account = $this->accounts->account;
        self::assertInstanceOf(Account::class, $account);
        self::assertSame($id, $account->id());
        self::assertSame('jean@example.test', $account->email());
        self::assertSame('hash:' . $password, $account->passwordHash());
        self::assertSame(ActorRole::Agent, $account->role());
    }

    public function testRefusesAnAlreadyUsedEmail(): void
    {
        ($this->createAccount)('jean@example.test', str_repeat('a', 16), ActorRole::Owner);

        $this->expectException(IdentityError::class);
        $this->expectExceptionMessageIsOrContains('Un compte existe déjà pour l\'adresse "jean@example.test".');

        ($this->createAccount)(' JEAN@example.test', str_repeat('b', 16), ActorRole::Agent);
    }
}
