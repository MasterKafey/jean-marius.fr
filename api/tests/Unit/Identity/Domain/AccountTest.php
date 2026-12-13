<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\Account;
use App\Identity\Domain\InvalidAccount;
use App\Shared\Domain\ActorRole;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccountTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'));
    }

    public function testRegisterNormalizesEmailAndKeepsAttributes(): void
    {
        $account = Account::register('  Jean.Marius@Example.TEST ', 'hash', ActorRole::Owner, $this->now);

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $account->id());
        self::assertSame('jean.marius@example.test', $account->email());
        self::assertSame('hash', $account->passwordHash());
        self::assertSame(ActorRole::Owner, $account->role());
        self::assertEquals($this->now, $account->createdAt());
    }

    public function testRehashReplacesOnlyThePasswordHash(): void
    {
        $account = Account::register('jean@example.test', 'old-hash', ActorRole::Owner, $this->now);
        $id = $account->id();

        $account->rehashPassword('new-hash');

        self::assertSame('new-hash', $account->passwordHash());
        self::assertSame($id, $account->id());
        self::assertSame('jean@example.test', $account->email());
        self::assertSame(ActorRole::Owner, $account->role());
    }

    public function testActorCarriesIdAndRole(): void
    {
        $account = Account::register('agent@example.test', 'hash', ActorRole::Agent, $this->now);

        $actor = $account->actor();

        self::assertSame($account->id(), $actor->accountId);
        self::assertSame(ActorRole::Agent, $actor->role);
    }

    public function testNormalizeEmailLowercasesAndTrims(): void
    {
        self::assertSame('élodie@example.test', Account::normalizeEmail(" \tÉlodie@Example.test\n"));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidEmails(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'no at sign' => ['jean.example.test'];
        yield 'no domain' => ['jean@'];
    }

    #[DataProvider('invalidEmails')]
    public function testInvalidEmailIsRejected(string $email): void
    {
        $this->expectException(InvalidAccount::class);
        $this->expectExceptionMessageIsOrContains('Adresse e-mail invalide.');

        Account::register($email, 'hash', ActorRole::Agent, $this->now);
    }

    public function testEmailLongerThan180CharactersIsRejected(): void
    {
        $this->expectException(InvalidAccount::class);

        Account::register(str_repeat('a', 64) . '@' . str_repeat('b', 60) . '.' . str_repeat('c', 50) . '.test', 'hash', ActorRole::Agent, $this->now);
    }

    public function testEmailOf180CharactersIsAccepted(): void
    {
        $email = str_repeat('a', 64) . '@' . str_repeat('b', 60) . '.' . str_repeat('c', 49) . '.test'; // 180 caractères
        self::assertSame($email, Account::register($email, 'hash', ActorRole::Agent, $this->now)->email());
    }
}
