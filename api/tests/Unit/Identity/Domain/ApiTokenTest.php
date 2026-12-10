<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\ApiToken;
use App\Identity\Domain\ApiTokenKind;
use App\Identity\Domain\InvalidApiToken;
use PHPUnit\Framework\TestCase;

final class ApiTokenTest extends TestCase
{
    private const string ACCOUNT_ID = '0193b8a0-0000-7000-8000-000000000001';

    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'));
    }

    public function testStoredHashIsSha256OfPlainTokenAndNeverThePlainToken(): void
    {
        [$token, $plain] = ApiToken::issue(self::ACCOUNT_ID, ApiTokenKind::Personal, 'ci', $this->now);

        self::assertMatchesRegularExpression('/^jm_[A-Za-z0-9_-]{43}$/', $plain);
        self::assertNotSame($plain, $token->tokenHash());
        self::assertSame(hash('sha256', $plain), $token->tokenHash());
        self::assertSame(ApiToken::hashOf($plain), $token->tokenHash());
    }

    public function testIssuedTokensAreUnique(): void
    {
        [$first, $firstPlain] = ApiToken::issue(self::ACCOUNT_ID, ApiTokenKind::Session, 'session', $this->now);
        [$second, $secondPlain] = ApiToken::issue(self::ACCOUNT_ID, ApiTokenKind::Session, 'session', $this->now);

        self::assertNotSame($firstPlain, $secondPlain);
        self::assertNotSame($first->id(), $second->id());
    }

    public function testIssueExposesItsAttributes(): void
    {
        [$token] = ApiToken::issue(self::ACCOUNT_ID, ApiTokenKind::Personal, '  ci deploy  ', $this->now);

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $token->id());
        self::assertSame(self::ACCOUNT_ID, $token->accountId());
        self::assertSame(ApiTokenKind::Personal, $token->kind());
        self::assertSame('ci deploy', $token->name());
        self::assertEquals($this->now, $token->createdAt());
        self::assertNull($token->revokedAt());
    }

    public function testSessionTokenExpiresTwelveHoursAfterIssue(): void
    {
        [$token] = ApiToken::issue(self::ACCOUNT_ID, ApiTokenKind::Session, 'session', $this->now);

        self::assertEquals($this->now->modify('+12 hours'), $token->expiresAt());
        self::assertTrue($token->isUsable($this->now));
        self::assertTrue($token->isUsable($this->now->modify('+12 hours -1 second')));
        self::assertFalse($token->isUsable($this->now->modify('+12 hours')));
        self::assertFalse($token->isUsable($this->now->modify('+12 hours +1 second')));
    }

    public function testPersonalTokenDoesNotExpire(): void
    {
        [$token] = ApiToken::issue(self::ACCOUNT_ID, ApiTokenKind::Personal, 'ci', $this->now);

        self::assertNull($token->expiresAt());
        self::assertTrue($token->isUsable($this->now->modify('+10 years')));
    }

    public function testRevokedTokenIsUnusable(): void
    {
        [$token] = ApiToken::issue(self::ACCOUNT_ID, ApiTokenKind::Personal, 'ci', $this->now);
        $revokedAt = $this->now->modify('+1 hour');

        $token->revoke($revokedAt);

        self::assertFalse($token->isUsable($revokedAt));
        self::assertFalse($token->isUsable($this->now));
        self::assertEquals($revokedAt, $token->revokedAt());
    }

    public function testRevokingTwiceKeepsTheFirstRevocationDate(): void
    {
        [$token] = ApiToken::issue(self::ACCOUNT_ID, ApiTokenKind::Session, 'session', $this->now);
        $first = $this->now->modify('+1 minute');

        $token->revoke($first);
        $token->revoke($this->now->modify('+2 minutes'));

        self::assertEquals($first, $token->revokedAt());
    }

    public function testBlankNameIsRejected(): void
    {
        $this->expectException(InvalidApiToken::class);
        $this->expectExceptionMessageIsOrContains('Le nom du jeton est obligatoire.');

        ApiToken::issue(self::ACCOUNT_ID, ApiTokenKind::Personal, "  \t ", $this->now);
    }

    public function testNameOfOneHundredCharactersIsAccepted(): void
    {
        [$token] = ApiToken::issue(self::ACCOUNT_ID, ApiTokenKind::Personal, str_repeat('é', 100), $this->now);

        self::assertSame(str_repeat('é', 100), $token->name());
    }

    public function testNameLongerThanOneHundredCharactersIsRejected(): void
    {
        $this->expectException(InvalidApiToken::class);
        $this->expectExceptionMessageIsOrContains('Le nom du jeton ne doit pas dépasser 100 caractères.');

        ApiToken::issue(self::ACCOUNT_ID, ApiTokenKind::Personal, str_repeat('a', 101), $this->now);
    }
}
