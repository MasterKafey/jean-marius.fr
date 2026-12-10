<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\IdentityError;
use App\Identity\Application\IssuePersonalToken;
use App\Identity\Domain\Account;
use App\Shared\Domain\ActorRole;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class IssuePersonalTokenTest extends TestCase
{
    private InMemoryAccounts $accounts;
    private InMemoryTokens $tokens;
    private IssuePersonalToken $issue;

    protected function setUp(): void
    {
        $this->accounts = new InMemoryAccounts();
        $this->tokens = new InMemoryTokens();
        $this->issue = new IssuePersonalToken($this->accounts, $this->tokens, new MockClock('2026-12-10 12:00:00'));
    }

    public function testIssuesAPersonalTokenForTheAgentAccount(): void
    {
        $this->accounts->save(Account::register('agent@example.test', 'hash', ActorRole::Agent, new \DateTimeImmutable('2026-12-10')));

        $issued = ($this->issue)(' Agent@Example.test ', 'ci');

        self::assertCount(1, $this->tokens->saved);
        self::assertSame($this->tokens->saved[0]->id(), $issued->id);
        self::assertMatchesRegularExpression('/^jm_[A-Za-z0-9_-]{43}$/', $issued->token);
    }

    public function testRefusesAPersonalTokenForTheOwnerAccount(): void
    {
        $this->accounts->save(Account::register('jean@example.test', 'hash', ActorRole::Owner, new \DateTimeImmutable('2026-12-10')));

        try {
            ($this->issue)('jean@example.test', 'ci');
            self::fail('IdentityError expected');
        } catch (IdentityError $e) {
            self::assertSame('Les jetons personnels sont réservés au compte agent.', $e->getMessage());
        }

        self::assertSame([], $this->tokens->saved);
    }
}
