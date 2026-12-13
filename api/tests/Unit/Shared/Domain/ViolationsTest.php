<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Validation\Violations;
use PHPUnit\Framework\TestCase;

final class ViolationsTest extends TestCase
{
    public function testCountAvecUnMinimumSuperieurAUnNommeLeMinimum(): void
    {
        $violations = new Violations();
        $violations->count('f', 1, 2, 6);

        self::assertSame([['field' => 'f', 'message' => 'Au moins 2 éléments.']], $violations->all());
    }

    public function testCountAvecUnMinimumDUnGardeLeMessageHistorique(): void
    {
        $violations = new Violations();
        $violations->count('f', 0, 1, 6);

        self::assertSame([['field' => 'f', 'message' => 'Au moins un élément.']], $violations->all());
    }

    public function testCountAuDessusDuMaximum(): void
    {
        $violations = new Violations();
        $violations->count('f', 7, 1, 6);

        self::assertSame([['field' => 'f', 'message' => '6 éléments maximum.']], $violations->all());
    }
}
