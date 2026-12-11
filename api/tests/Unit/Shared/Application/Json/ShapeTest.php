<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Json;

use App\Shared\Application\Json\Leaf;
use App\Shared\Application\Json\ListShape;
use App\Shared\Application\Json\ObjectShape;
use App\Shared\Application\Json\TaggedShape;
use App\Shared\Application\JsonType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShapeTest extends TestCase
{
    private const string INVALID = 'Valeur invalide.';

    private function link(): ObjectShape
    {
        return new ObjectShape(['label' => new Leaf(JsonType::String), 'href' => new Leaf(JsonType::String)]);
    }

    private function blocks(): ListShape
    {
        return new ListShape(new TaggedShape('type', [
            'hero' => new ObjectShape([
                'id' => new Leaf(JsonType::String),
                'type' => new Leaf(JsonType::String),
                'eyebrow' => new Leaf(JsonType::NullableString),
                'primaryCta' => $this->link(),
                'secondaryCta' => new ObjectShape(['label' => new Leaf(JsonType::String), 'href' => new Leaf(JsonType::String)], nullable: true),
            ]),
            'steps' => new ObjectShape([
                'id' => new Leaf(JsonType::String),
                'type' => new Leaf(JsonType::String),
                'items' => new ListShape(new ObjectShape(['title' => new Leaf(JsonType::String)])),
                'links' => new ListShape($this->link(), nullable: true),
            ]),
        ]));
    }

    /**
     * Décodée comme le fait l'API pour vérifier une forme : objets JSON en \stdClass.
     */
    private function json(string $json): mixed
    {
        return json_decode($json, false, 16, \JSON_THROW_ON_ERROR);
    }

    public function testWellTypedValueHasNoViolation(): void
    {
        $value = $this->json('[{"id":"a","type":"hero","eyebrow":null,"primaryCta":{"label":"A","href":"/"},"secondaryCta":null},'
            . '{"id":"b","type":"steps","items":[{"title":"Un"}],"links":null}]');

        self::assertSame([], $this->blocks()->violations($value, 'blocks'));
    }

    public function testAbsentKeysAreLeftToTheDomain(): void
    {
        self::assertSame([], $this->blocks()->violations($this->json('[{"type":"hero"}, {}]'), 'blocks'));
    }

    public function testUnknownTagIsLeftToTheDomain(): void
    {
        self::assertSame([], $this->blocks()->violations($this->json('[{"type":"carousel","whatever":1}]'), 'blocks'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function wrongValues(): iterable
    {
        yield 'objet vide à la place d\'une liste' => ['{}', 'blocks'];
        yield 'objet à clés numériques à la place d\'une liste' => ['{"0":{"type":"hero"}}', 'blocks'];
        yield 'élément qui n\'est pas un objet' => ['["hero"]', 'blocks[0]'];
        yield 'liste vide à la place d\'un objet' => ['[[]]', 'blocks[0]'];
        yield 'discriminant mal typé' => ['[{"type":4}]', 'blocks[0].type'];
        yield 'discriminant nul' => ['[{"type":null}]', 'blocks[0].type'];
        yield 'champ inconnu' => ['[{"type":"hero","titel":"x"}]', 'blocks[0].titel'];
        yield 'texte nul non facultatif' => ['[{"type":"hero","id":null}]', 'blocks[0].id'];
        yield 'objet imbriqué mal typé' => ['[{"type":"hero","primaryCta":"/"}]', 'blocks[0].primaryCta'];
        yield 'objet obligatoire nul' => ['[{"type":"hero","primaryCta":null}]', 'blocks[0].primaryCta'];
        yield 'liste à la place d\'un objet imbriqué' => ['[{"type":"hero","primaryCta":[]}]', 'blocks[0].primaryCta'];
        yield 'champ d\'un objet imbriqué' => ['[{"type":"hero","primaryCta":{"href":1}}]', 'blocks[0].primaryCta.href'];
        yield 'champ inconnu d\'un objet imbriqué' => ['[{"type":"hero","secondaryCta":{"url":"/"}}]', 'blocks[0].secondaryCta.url'];
        yield 'champ d\'un élément de liste' => ['[{"type":"hero"},{"type":"steps","items":[{"title":"a"},{"title":2}]}]', 'blocks[1].items[1].title'];
        yield 'liste obligatoire nulle' => ['[{"type":"steps","items":null}]', 'blocks[0].items'];
        yield 'objet à la place d\'une liste imbriquée' => ['[{"type":"steps","items":{}}]', 'blocks[0].items'];
        yield 'lien d\'une liste facultative' => ['[{"type":"steps","links":[{"label":true}]}]', 'blocks[0].links[0].label'];
    }

    #[DataProvider('wrongValues')]
    public function testWrongTypeIsReportedAtItsPath(string $json, string $field): void
    {
        self::assertSame([['field' => $field, 'message' => self::INVALID]], $this->blocks()->violations($this->json($json), 'blocks'));
    }

    public function testEveryWrongValueIsReported(): void
    {
        $value = $this->json('[{"type":"hero","id":1,"eyebrow":2},{"type":"steps","items":[{"title":3}]}]');

        self::assertSame([
            ['field' => 'blocks[0].id', 'message' => self::INVALID],
            ['field' => 'blocks[0].eyebrow', 'message' => self::INVALID],
            ['field' => 'blocks[1].items[0].title', 'message' => self::INVALID],
        ], $this->blocks()->violations($value, 'blocks'));
    }

    public function testRootObjectNamesItsKeysWithoutPrefix(): void
    {
        $changes = new ObjectShape(['seoTitle' => new Leaf(JsonType::NullableString), 'blocks' => $this->blocks()]);

        self::assertSame(
            [['field' => 'seoTitle', 'message' => self::INVALID], ['field' => 'blocks[0].type', 'message' => self::INVALID]],
            $changes->violationsAt($this->json('{"seoTitle":3,"blocks":[{"type":false}]}'), 'changes', ''),
        );
        self::assertSame([['field' => 'changes', 'message' => self::INVALID]], $changes->violationsAt($this->json('[]'), 'changes', ''));
        self::assertSame([['field' => 'changes', 'message' => self::INVALID]], $changes->violationsAt(null, 'changes', ''));
        self::assertSame([], $changes->violationsAt($this->json('{}'), 'changes', ''));
    }

    public function testLeafRefusesContainerTypes(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Leaf(JsonType::Object);
    }
}
