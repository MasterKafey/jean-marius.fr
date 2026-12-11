<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application;

use App\Shared\Application\JsonType;
use App\Shared\Application\RequestShape;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequestShapeTest extends TestCase
{
    private const array SHAPE = [
        'text' => JsonType::String,
        'role' => JsonType::NullableString,
        'rating' => JsonType::NullableInt,
    ];

    public function testWellTypedOrAbsentValuesPass(): void
    {
        self::assertSame([], RequestShape::violations(['text' => 'a', 'role' => null, 'rating' => 3], self::SHAPE, 'body'));
        self::assertSame([], RequestShape::violations(['text' => ''], self::SHAPE, 'body'));
        self::assertSame([], RequestShape::violations([], self::SHAPE, 'body'));
    }

    public function testPresentValueOfTheWrongTypeIsReportedAtItsPath(): void
    {
        self::assertSame(
            [
                ['field' => 'text', 'message' => 'Valeur invalide.'],
                ['field' => 'role', 'message' => 'Valeur invalide.'],
                ['field' => 'rating', 'message' => 'Valeur invalide.'],
            ],
            RequestShape::violations(['text' => null, 'role' => 12, 'rating' => '5'], self::SHAPE, 'body'),
        );
    }

    public function testPrefixBuildsNestedPaths(): void
    {
        self::assertSame(
            [['field' => 'blocks[2].rating', 'message' => 'Valeur invalide.']],
            RequestShape::violations(['rating' => 4.5], self::SHAPE, 'blocks[2]', 'blocks[2].'),
        );
    }

    public function testUnknownKeyIsReported(): void
    {
        self::assertSame(
            [['field' => 'note', 'message' => 'Valeur invalide.'], ['field' => '0', 'message' => 'Valeur invalide.']],
            RequestShape::violations(['note' => 5, 0 => 'x', 'text' => 'a'], self::SHAPE, 'body'),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function notAnObject(): iterable
    {
        yield 'null' => [null];
        yield 'texte' => ['texte'];
        yield 'nombre' => [3];
        yield 'liste' => [['a', 'b']];
    }

    #[DataProvider('notAnObject')]
    public function testValueThatIsNotAnObjectIsReportedOnItsField(mixed $value): void
    {
        self::assertSame([['field' => 'changes', 'message' => 'Valeur invalide.']], RequestShape::violations($value, self::SHAPE, 'changes'));
    }

    /**
     * @return iterable<string, array{JsonType, list<mixed>, list<mixed>}>
     */
    public static function types(): iterable
    {
        yield 'texte' => [JsonType::String, ['', 'a'], [null, 1, 1.5, true, [], ['a']]];
        yield 'texte ou null' => [JsonType::NullableString, ['', null], [1, false, ['a' => 'b']]];
        yield 'entier' => [JsonType::Int, [0, -3], [null, 1.0, '1', true, []]];
        yield 'entier ou null' => [JsonType::NullableInt, [1, null], [1.5, '1', false]];
        yield 'nombre' => [JsonType::Number, [1, 1.5], [null, '1', true]];
        yield 'nombre ou null' => [JsonType::NullableNumber, [1, 1.5, null], ['1', true]];
        yield 'booléen' => [JsonType::Bool, [true, false], [null, 0, 'true']];
        yield 'objet' => [JsonType::Object, [[], ['a' => 1]], [null, ['a'], 'a']];
        yield 'liste' => [JsonType::List, [[], ['a', 'b']], [null, ['a' => 1], 'a']];
    }

    /**
     * @param list<mixed> $accepted
     * @param list<mixed> $refused
     */
    #[DataProvider('types')]
    public function testJsonTypes(JsonType $type, array $accepted, array $refused): void
    {
        foreach ($accepted as $value) {
            self::assertTrue($type->accepts($value), var_export($value, true));
        }
        foreach ($refused as $value) {
            self::assertFalse($type->accepts($value), var_export($value, true));
        }
    }
}
