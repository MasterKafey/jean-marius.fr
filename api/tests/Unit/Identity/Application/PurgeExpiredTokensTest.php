<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\PurgeExpiredTokens;
use App\Identity\Domain\ApiToken;
use App\Identity\Domain\ApiTokenKind;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class PurgeExpiredTokensTest extends TestCase
{
    public function testDeletesTheTokensExpiredAtTheCurrentInstant(): void
    {
        $tokens = new InMemoryTokens();
        $clock = new MockClock('2026-12-13 12:00:00');
        [$expired] = ApiToken::issue('account', ApiTokenKind::Session, 'session', $clock->now()->modify('-13 hours'));
        [$valid] = ApiToken::issue('account', ApiTokenKind::Session, 'session', $clock->now()->modify('-11 hours'));
        $tokens->save($expired);
        $tokens->save($valid);

        $deleted = new PurgeExpiredTokens($tokens, $clock)();

        self::assertSame(1, $deleted);
        self::assertSame([$valid], $tokens->saved);
        self::assertEquals([$clock->now()], $tokens->purgedAt);
    }
}
