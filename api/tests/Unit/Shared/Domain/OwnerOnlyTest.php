<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\OwnerOnly;
use PHPUnit\Framework\TestCase;

final class OwnerOnlyTest extends TestCase
{
    public function testOwnerPasses(): void
    {
        OwnerOnly::assert(new Actor('owner', ActorRole::Owner));

        $this->addToAssertionCount(1);
    }

    public function testAgentIsForbidden(): void
    {
        $this->expectException(Forbidden::class);
        $this->expectExceptionMessageIsOrContains('Action réservée au compte de Jean.');

        OwnerOnly::assert(new Actor('agent', ActorRole::Agent));
    }
}
