<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\ActorOfEmail;
use App\Identity\Domain\Account;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use PHPUnit\Framework\TestCase;

final class ActorOfEmailTest extends TestCase
{
    public function testReturnsTheActorOfAnExistingAccount(): void
    {
        $accounts = new InMemoryAccounts();
        $account = Account::register('owner@example.test', 'hash', ActorRole::Owner, new \DateTimeImmutable('2026-12-10'));
        $accounts->save($account);

        $actor = new ActorOfEmail($accounts)(' OWNER@example.test ');

        self::assertInstanceOf(Actor::class, $actor);
        self::assertSame($account->id(), $actor->accountId);
        self::assertSame(ActorRole::Owner, $actor->role);
    }

    public function testReturnsNullForAnUnknownEmail(): void
    {
        self::assertNull(new ActorOfEmail(new InMemoryAccounts())('nobody@example.test'));
    }
}
