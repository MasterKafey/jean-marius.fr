<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pages;

use App\Blog\Domain\ArticleContent;
use App\Shared\Domain\Slug;
use App\Pages\Domain\Block\Blocks;
use App\Pages\Domain\InvalidPage;
use App\Pages\Domain\PageContent;
use PHPUnit\Framework\TestCase;

final class PageContentTest extends TestCase
{
    use PageFixtures;

    /**
     * @return array<string, mixed>
     */
    private function canonical(): array
    {
        return ['seoTitle' => 'Titre SEO', 'description' => 'Une description.', 'blocks' => self::fullBlocks()];
    }

    /**
     * @param list<array<string, mixed>> $blocks
     */
    private function page(array $blocks, ?string $seoTitle = null, string $description = ''): PageContent
    {
        return PageContent::fromArray(['seoTitle' => $seoTitle, 'description' => $description, 'blocks' => $blocks]);
    }

    public function testEmptyContentIsValid(): void
    {
        $empty = new PageContent();

        self::assertSame(['seoTitle' => null, 'description' => '', 'blocks' => []], $empty->toArray());
        self::assertSame([], $empty->violations());
        self::assertSame([], $empty->markdownFields());
    }

    public function testRoundTripThroughArray(): void
    {
        $content = PageContent::fromArray($this->canonical());

        self::assertSame($this->canonical(), $content->toArray());
        self::assertTrue(PageContent::fromArray($content->toArray())->equals($content));
        self::assertSame([], $content->violations());
    }

    public function testFromArrayTrimsAndToleratesMissingKeys(): void
    {
        $content = PageContent::fromArray(['seoTitle' => '  ', 'description' => ' Texte ', 'blocks' => 'rien']);

        self::assertSame(['seoTitle' => null, 'description' => 'Texte', 'blocks' => []], $content->toArray());
        self::assertSame(['seoTitle' => null, 'description' => '', 'blocks' => []], PageContent::fromArray([])->toArray());
    }

    public function testFromArrayRefusesUnknownBlockType(): void
    {
        $this->expectException(InvalidPage::class);

        PageContent::fromArray(['blocks' => [self::with(self::richText(1), ['type'], 'video')]]);
    }

    public function testSeoTitleAndDescriptionLimits(): void
    {
        self::assertSame([], $this->page([], str_repeat('é', 70), str_repeat('é', 160))->violations());
        self::assertSame(
            [
                ['field' => 'seoTitle', 'message' => '70 caractères maximum.'],
                ['field' => 'description', 'message' => '160 caractères maximum.'],
            ],
            $this->page([], str_repeat('é', 71), str_repeat('é', 161))->violations(),
        );
    }

    public function testViolationsIncludeBlocks(): void
    {
        $content = $this->page([self::richText(2), self::fullBlock('hero')], str_repeat('a', 71));

        self::assertSame(
            [
                ['field' => 'seoTitle', 'message' => '70 caractères maximum.'],
                ['field' => 'blocks[1].type', 'message' => "L'accroche doit être le premier bloc."],
            ],
            $content->violations(),
        );
    }

    public function testMarkdownFieldsComeFromBlocks(): void
    {
        self::assertSame(
            Blocks::fromArray(self::fullBlocks())->markdownFields(),
            PageContent::fromArray($this->canonical())->markdownFields(),
        );
    }

    public function testWithChangesReplacesOnlyGivenFields(): void
    {
        $content = PageContent::fromArray($this->canonical());

        $changed = $content->withChanges(['seoTitle' => '  Nouveau  ']);
        self::assertSame('Nouveau', $changed->seoTitle);
        self::assertSame('Une description.', $changed->description);
        self::assertSame($content->blocks, $changed->blocks);

        $changed = $content->withChanges(['seoTitle' => null, 'description' => ' Autre ']);
        self::assertNull($changed->seoTitle);
        self::assertSame('Autre', $changed->description);

        $changed = $content->withChanges(['blocks' => [self::richText(1)]]);
        self::assertSame([self::richText(1)], $changed->toArray()['blocks']);
        self::assertSame('Titre SEO', $changed->seoTitle);

        $blocks = Blocks::fromArray([self::richText(2)]);
        self::assertSame($blocks, $content->withChanges(['blocks' => $blocks])->blocks);
    }

    public function testWithChangesRefusesUnknownKeys(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Champ inconnu : title, body.');

        new PageContent()->withChanges(['title' => 'x', 'seoTitle' => 'y', 'body' => 'z']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badlyTypedChanges(): iterable
    {
        yield 'seoTitle' => [['seoTitle' => 12]];
        yield 'description' => [['description' => null]];
        yield 'blocks' => [['blocks' => 'texte']];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('badlyTypedChanges')]
    public function testWithChangesRefusesBadTypes(array $changes): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PageContent()->withChanges($changes);
    }

    public function testChangedFieldsReportMovedAndEditedBlocksOnly(): void
    {
        $old = $this->page([self::richText(1), self::richText(2), self::richText(3)], 'SEO', 'Description');

        self::assertSame([], $old->changedFields($old));

        $moved = $this->page([self::richText(2), self::richText(3), self::richText(1)], 'SEO', 'Description');
        self::assertSame(['blocks[' . self::id(1) . ']'], $old->changedFields($moved));

        $edited = $this->page([self::richText(1), self::richText(2, 'Autre'), self::richText(3)], 'SEO', 'Description');
        self::assertSame(['blocks[' . self::id(2) . ']'], $old->changedFields($edited));

        // 1 et 3 ont échangé leur place : un seul des deux compte comme déplacé, ici 1.
        $all = $this->page([self::richText(3, 'Autre'), self::richText(1), self::richText(4)], 'Autre SEO', 'Autre');
        self::assertSame(
            ['blocks[' . self::id(1) . ']', 'blocks[' . self::id(2) . ']', 'blocks[' . self::id(3) . ']', 'blocks[' . self::id(4) . ']', 'description', 'seoTitle'],
            $old->changedFields($all),
        );
    }

    public function testEqualsIgnoresJsonKeyOrder(): void
    {
        $shuffled = array_map(static function (array $block): array {
            $reversed = array_reverse($block, true);
            foreach ($reversed as $key => $value) {
                if (\is_array($value) && !array_is_list($value)) {
                    $reversed[$key] = array_reverse($value, true);
                }
            }

            return $reversed;
        }, self::fullBlocks());

        $content = PageContent::fromArray($this->canonical());
        $same = PageContent::fromArray(['blocks' => $shuffled, 'description' => 'Une description.', 'seoTitle' => 'Titre SEO']);

        self::assertTrue($content->equals($same));
        self::assertSame($content->toArray(), $same->toArray());
        self::assertFalse($content->equals($content->withChanges(['description' => 'Autre'])));
        self::assertFalse($content->equals($content->withChanges(['seoTitle' => 'Autre'])));
        self::assertFalse($content->equals($content->withChanges(['blocks' => [self::richText(1)]])));
    }

    public function testRebaseCarriesFieldsChangedOnlyByTheNewBase(): void
    {
        $oldBase = $this->page([self::richText(1)], 'SEO', 'Description');
        $revision = $oldBase->withChanges(['seoTitle' => 'SEO de la révision']);
        $newBase = $oldBase->withChanges(['seoTitle' => 'SEO en ligne', 'description' => 'En ligne', 'blocks' => [self::richText(2)]]);

        $rebased = $revision->rebase($oldBase, $newBase);

        self::assertSame('SEO de la révision', $rebased->seoTitle);
        self::assertSame('En ligne', $rebased->description);
        self::assertSame([self::richText(2)], $rebased->toArray()['blocks']);
    }

    public function testRebaseKeepsTheRevisionBlocksWhenBothSidesChangedThem(): void
    {
        $oldBase = $this->page([self::richText(1), self::richText(2)]);
        $revision = $oldBase->withChanges(['blocks' => [self::richText(2), self::richText(1)]]);
        $newBase = $oldBase->withChanges(['blocks' => [self::richText(1, 'En ligne'), self::richText(2)], 'description' => 'En ligne']);

        $rebased = $revision->rebase($oldBase, $newBase);

        self::assertSame([self::richText(2), self::richText(1)], $rebased->toArray()['blocks']);
        self::assertSame('En ligne', $rebased->description);
    }

    public function testComparingWithAnotherContentTypeIsAProgrammingError(): void
    {
        $other = new ArticleContent('Titre', Slug::fromString('titre'));

        foreach ([
            static fn(PageContent $c): mixed => $c->equals($other),
            static fn(PageContent $c): mixed => $c->changedFields($other),
            static fn(PageContent $c): mixed => $c->rebase($other, $c),
            static fn(PageContent $c): mixed => $c->rebase($c, $other),
        ] as $call) {
            try {
                $call(new PageContent());
                self::fail('Une \LogicException était attendue.');
            } catch (\LogicException $e) {
                self::assertStringContainsString(ArticleContent::class, $e->getMessage());
            }
        }
    }
}
