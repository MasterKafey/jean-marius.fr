<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Forbidden;
use PHPUnit\Framework\TestCase;

final class ForbiddenTest extends TestCase
{
    public function testOwnerOnlyCarriesTheFrenchMessage(): void
    {
        self::assertSame('Action réservée au compte de Jean.', Forbidden::ownerOnly()->getMessage());
    }
}
