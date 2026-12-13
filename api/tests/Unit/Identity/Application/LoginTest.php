<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\InvalidCredentials;
use App\Identity\Application\Login;
use App\Identity\Domain\Account;
use App\Identity\Domain\ApiToken;
use App\Shared\Domain\ActorRole;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class LoginTest extends TestCase
{
    private RecordingHasher $hasher;
    private InMemoryAccounts $accounts;
    private InMemoryTokens $tokens;
    private Login $login;

    protected function setUp(): void
    {
        $this->hasher = new RecordingHasher();
        $this->accounts = new InMemoryAccounts();
        $this->tokens = new InMemoryTokens();
        $this->login = new Login($this->accounts, $this->tokens, $this->hasher, new MockClock('2026-12-10 12:00:00'));
    }

    public function testUnknownAccountStillVerifiesAPasswordAgainstTheDummyHash(): void
    {
        try {
            ($this->login)('nobody@example.test', 'secret');
            self::fail('InvalidCredentials expected');
        } catch (InvalidCredentials $e) {
            self::assertSame('Identifiants invalides.', $e->getMessage());
        }

        self::assertSame([['dummy-hash', 'secret']], $this->hasher->verified);
        self::assertSame([], $this->tokens->saved);
    }

    public function testWrongPasswordVerifiesAgainstTheAccountHash(): void
    {
        $this->accounts->account = Account::register('jean@example.test', 'hash:right', ActorRole::Owner, new \DateTimeImmutable());

        try {
            ($this->login)('Jean@Example.test', 'wrong');
            self::fail('InvalidCredentials expected');
        } catch (InvalidCredentials) {
        }

        self::assertSame([['hash:right', 'wrong']], $this->hasher->verified);
        self::assertSame([], $this->tokens->saved);
    }

    public function testValidCredentialsIssueAndSaveASessionToken(): void
    {
        $this->accounts->account = Account::register('jean@example.test', 'hash:right', ActorRole::Agent, new \DateTimeImmutable());

        $issued = ($this->login)(' JEAN@example.test ', 'right');

        self::assertCount(1, $this->tokens->saved);
        self::assertSame($this->tokens->saved[0]->id(), $issued->id);
        self::assertSame(ApiToken::hashOf($issued->token), $this->tokens->saved[0]->tokenHash());
        self::assertSame(ActorRole::Agent, $issued->role);
        self::assertSame('2026-12-11T00:00:00+00:00', $issued->expiresAt?->format(\DATE_ATOM));
        self::assertSame(0, $this->accounts->saves, 'a current hash is not rehashed');
    }

    public function testValidCredentialsRehashAnOutdatedHash(): void
    {
        $this->accounts->account = Account::register('jean@example.test', 'legacy:right', ActorRole::Owner, new \DateTimeImmutable());

        ($this->login)('jean@example.test', 'right');

        self::assertSame(1, $this->accounts->saves);
        self::assertSame('hash:right', $this->accounts->account->passwordHash());
        self::assertCount(1, $this->tokens->saved);
    }

    public function testWrongPasswordNeverRehashes(): void
    {
        $this->accounts->account = Account::register('jean@example.test', 'legacy:right', ActorRole::Owner, new \DateTimeImmutable());

        try {
            ($this->login)('jean@example.test', 'wrong');
            self::fail('InvalidCredentials expected');
        } catch (InvalidCredentials) {
        }

        self::assertSame(0, $this->accounts->saves);
        self::assertSame('legacy:right', $this->accounts->account->passwordHash());
    }
}
