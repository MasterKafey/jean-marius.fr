<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\InvalidCredentials;
use App\Identity\Application\Login;
use App\Identity\Application\PasswordHasher;
use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use App\Identity\Domain\ApiToken;
use App\Identity\Domain\ApiTokenRepository;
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
    }
}

final class RecordingHasher implements PasswordHasher
{
    /** @var list<array{string, string}> */
    public array $verified = [];

    #[\Override]
    public function hash(#[\SensitiveParameter] string $plainPassword): string
    {
        return 'hash:' . $plainPassword;
    }

    #[\Override]
    public function verify(string $hash, #[\SensitiveParameter] string $plainPassword): bool
    {
        $this->verified[] = [$hash, $plainPassword];

        return $hash === 'hash:' . $plainPassword;
    }

    #[\Override]
    public function dummyHash(): string
    {
        return 'dummy-hash';
    }
}

final class InMemoryAccounts implements AccountRepository
{
    public ?Account $account = null;

    #[\Override]
    public function ofEmail(string $email): ?Account
    {
        return $this->account?->email() === $email ? $this->account : null;
    }

    #[\Override]
    public function ofId(string $id): ?Account
    {
        return $this->account?->id() === $id ? $this->account : null;
    }

    #[\Override]
    public function save(Account $account): void
    {
        $this->account = $account;
    }
}

final class InMemoryTokens implements ApiTokenRepository
{
    /** @var list<ApiToken> */
    public array $saved = [];

    #[\Override]
    public function ofHash(string $tokenHash): ?ApiToken
    {
        return null;
    }

    #[\Override]
    public function ofId(string $id): ?ApiToken
    {
        return null;
    }

    #[\Override]
    public function save(ApiToken $token): void
    {
        $this->saved[] = $token;
    }
}
