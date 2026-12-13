<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Validation\FigureNumber;
use App\Shared\Domain\Validation\Violations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FigureNumberTest extends TestCase
{
    public function testNormalizeRangeUnFlottantEntierEnEntier(): void
    {
        self::assertSame(12, FigureNumber::normalize(12.0));
    }

    public function testNormalizeLaisseUnDecimalEtNull(): void
    {
        self::assertSame(1.5, FigureNumber::normalize(1.5));
        self::assertNull(FigureNumber::normalize(null));
    }

    public function testNormalizeLaisseUnFlottantTropGrand(): void
    {
        self::assertSame(1e13, FigureNumber::normalize(1e13));
    }

    /**
     * @return iterable<string, array{int|float|null, ?string}>
     */
    public static function cases(): iterable
    {
        yield 'absent' => [null, Violations::REQUIRED];
        yield 'infini' => [\INF, FigureNumber::INVALID_VALUE];
        yield 'NAN' => [\NAN, FigureNumber::INVALID_VALUE];
        yield 'trop grand' => [1e12 + 1, FigureNumber::VALUE_TOO_LARGE];
        yield 'trop grand négatif' => [-1e12 - 1, FigureNumber::VALUE_TOO_LARGE];
        yield 'trois décimales' => [1.234, FigureNumber::TOO_MANY_DECIMALS];
        yield 'deux décimales' => [86.84, null];
        yield 'négatif' => [-0.5, null];
        yield 'zéro' => [0, null];
        yield 'maximum' => [1_000_000_000_000, null];
    }

    #[DataProvider('cases')]
    public function testCheck(int|float|null $value, ?string $expected): void
    {
        $violations = new Violations();
        FigureNumber::check($violations, 'v', $value);

        self::assertSame(
            null === $expected ? [] : [['field' => 'v', 'message' => $expected]],
            $violations->all(),
        );
    }
}
