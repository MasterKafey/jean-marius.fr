<?php

declare(strict_types=1);

namespace App\Tests\Unit\Blog\Domain;

use App\Blog\Domain\ArticleContent;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Slug;
use App\Shared\Domain\Revision\RevisableContent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArticleContentTest extends TestCase
{
    private function draft(): ArticleContent
    {
        return new ArticleContent('Titre', Slug::fromString('titre'));
    }

    private function complete(): ArticleContent
    {
        return new ArticleContent('Titre', Slug::fromString('titre'), null, 'Description', 'Corps', 'cat-1');
    }

    public function testDraftWithoutDescriptionIsValid(): void
    {
        self::assertSame([], $this->draft()->violations(false));
    }

    public function testPublishingWithoutDescriptionIsRefused(): void
    {
        self::assertContains(
            ['field' => 'description', 'message' => 'La description est obligatoire pour publier.'],
            $this->draft()->violations(true),
        );
    }

    public function testPublicationRequiresBodyAndCategory(): void
    {
        self::assertSame(
            [
                ['field' => 'description', 'message' => 'La description est obligatoire pour publier.'],
                ['field' => 'body', 'message' => 'Le contenu est obligatoire pour publier.'],
                ['field' => 'categoryId', 'message' => 'Choisissez une catégorie.'],
            ],
            $this->draft()->violations(true),
        );
    }

    public function testCompleteContentHasNoViolations(): void
    {
        self::assertSame([], $this->complete()->violations(true));
    }

    public function testCoverWithoutAltIsRefusedForPublication(): void
    {
        $content = $this->complete()->withChanges(['coverMediaId' => 'media-1']);

        self::assertSame([], $content->violations(false));
        self::assertSame(
            [['field' => 'coverAlt', 'message' => "Décrivez l'image de couverture."]],
            $content->violations(true),
        );
        self::assertSame([], $content->withChanges(['coverAlt' => 'Un chat'])->violations(true));
    }

    public function testTitleIsRequiredEvenForDrafts(): void
    {
        $content = $this->draft()->withChanges(['title' => '   ']);

        self::assertSame([['field' => 'title', 'message' => 'Le titre est obligatoire.']], $content->violations(false));
    }

    public function testTitleLimitIsOneHundredTwentyCharacters(): void
    {
        self::assertSame([], $this->draft()->withChanges(['title' => str_repeat('a', 120)])->violations(false));
        self::assertSame(
            [['field' => 'title', 'message' => '120 caractères maximum.']],
            $this->draft()->withChanges(['title' => str_repeat('a', 121)])->violations(false),
        );
    }

    public function testLengthIsCountedInCharactersNotBytes(): void
    {
        self::assertSame([], $this->draft()->withChanges(['title' => str_repeat('é', 120)])->violations(false));
        self::assertSame([], $this->draft()->withChanges(['description' => str_repeat('€', 160)])->violations(false));
    }

    public function testOtherLimits(): void
    {
        $at = fn(string $field, int $n): array => $this->draft()->withChanges([$field => str_repeat('a', $n)])->violations(false);

        self::assertSame([], $at('seoTitle', 70));
        self::assertSame([['field' => 'seoTitle', 'message' => '70 caractères maximum.']], $at('seoTitle', 71));
        self::assertSame([], $at('description', 160));
        self::assertSame([['field' => 'description', 'message' => '160 caractères maximum.']], $at('description', 161));
        self::assertSame([], $at('body', 100_000));
        self::assertSame([['field' => 'body', 'message' => "100\u{00A0}000 caractères maximum."]], $at('body', 100_001));
        self::assertSame([], $at('coverAlt', 200));
        self::assertSame([['field' => 'coverAlt', 'message' => '200 caractères maximum.']], $at('coverAlt', 201));
    }

    public function testTextIsTrimmedAndEmptyOptionalsBecomeNull(): void
    {
        $content = new ArticleContent('  Titre  ', Slug::fromString('titre'), '   ', ' d ', "\n corps \n", ' ', '', '  ');

        self::assertSame('Titre', $content->title);
        self::assertNull($content->seoTitle);
        self::assertSame('d', $content->description);
        self::assertSame('corps', $content->body);
        self::assertNull($content->categoryId);
        self::assertNull($content->coverMediaId);
        self::assertNull($content->coverAlt);
        self::assertSame('x', $content->withChanges(['seoTitle' => ' x '])->seoTitle);
    }

    public function testWithChangesKeepsOtherFieldsAndAcceptsEachKey(): void
    {
        $changed = $this->complete()->withChanges([
            'title' => 'Nouveau',
            'seoTitle' => 'SEO',
            'slug' => 'nouveau',
            'description' => 'D2',
            'body' => 'B2',
            'categoryId' => 'cat-2',
            'coverMediaId' => 'm',
            'coverAlt' => 'alt',
        ]);

        self::assertSame('Nouveau', $changed->title);
        self::assertSame('SEO', $changed->seoTitle);
        self::assertSame('nouveau', $changed->slug->value);
        self::assertSame('D2', $changed->description);
        self::assertSame('B2', $changed->body);
        self::assertSame('cat-2', $changed->categoryId);
        self::assertSame('m', $changed->coverMediaId);
        self::assertSame('alt', $changed->coverAlt);

        $partial = $changed->withChanges(['title' => 'Autre']);
        self::assertSame('Autre', $partial->title);
        self::assertSame('SEO', $partial->seoTitle);
        self::assertSame('nouveau', $partial->slug->value);
        self::assertSame('cat-2', $partial->categoryId);
        self::assertSame('alt', $partial->coverAlt);
        self::assertSame('D2', $partial->description);
        self::assertSame('B2', $partial->body);
        self::assertSame('m', $partial->coverMediaId);
    }

    public function testWithChangesCanClearOptionalFields(): void
    {
        $content = $this->complete()->withChanges(['coverMediaId' => 'm', 'coverAlt' => 'a', 'categoryId' => null]);
        $cleared = $content->withChanges(['coverMediaId' => null, 'coverAlt' => null]);

        self::assertNull($cleared->coverMediaId);
        self::assertNull($cleared->coverAlt);
        self::assertNull($cleared->categoryId);
    }

    public function testWithChangesRefusesUnknownKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->draft()->withChanges(['status' => 'published']);
    }

    public function testWithChangesRefusesBadSlugString(): void
    {
        $this->expectException(InvalidArticle::class);
        $this->draft()->withChanges(['slug' => 'Bad_Slug']);
    }

    public function testWithChangesAcceptsSlugObjectAndRefusesOtherTypes(): void
    {
        self::assertSame('autre', $this->draft()->withChanges(['slug' => Slug::fromString('autre')])->slug->value);

        $this->expectException(\InvalidArgumentException::class);
        $this->draft()->withChanges(['slug' => 12]);
    }

    public function testWithChangesRefusesNonStringValues(): void
    {
        foreach ([['title' => 12], ['seoTitle' => 12], ['categoryId' => false]] as $changes) {
            try {
                $this->draft()->withChanges($changes);
                self::fail('InvalidArgumentException attendue.');
            } catch (\InvalidArgumentException $e) {
                self::assertStringStartsWith('Le champ ' . array_key_first($changes) . ' doit être une chaîne', $e->getMessage());
            }
        }
    }

    public function testWithChangesRefusesNullSlug(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->draft()->withChanges(['slug' => null]);
    }

    public function testEquals(): void
    {
        self::assertTrue($this->complete()->equals($this->complete()));
        foreach (['title' => 'x', 'seoTitle' => 'x', 'slug' => 'x', 'description' => 'x', 'body' => 'x', 'categoryId' => 'x', 'coverMediaId' => 'x', 'coverAlt' => 'x'] as $key => $value) {
            self::assertFalse($this->complete()->equals($this->complete()->withChanges([$key => $value])), $key);
            self::assertSame([$key], $this->complete()->changedFields($this->complete()->withChanges([$key => $value])), $key);
        }
    }

    public function testRebaseCarriesUntouchedFieldsAndKeepsConflicts(): void
    {
        $all = ['title' => 'x', 'seoTitle' => 'x', 'slug' => 'x', 'description' => 'x', 'body' => 'x', 'categoryId' => 'x', 'coverMediaId' => 'x', 'coverAlt' => 'x'];
        $newBase = $this->complete()->withChanges($all);

        self::assertTrue($newBase->equals($this->complete()->rebase($this->complete(), $newBase)));

        $revision = $this->complete()->withChanges(['title' => 'Titre agent', 'body' => 'Corps agent']);
        $rebased = $revision->rebase($this->complete(), $newBase);

        self::assertSame(['body', 'title'], $newBase->changedFields($rebased));
        self::assertSame('Titre agent', $rebased->title);
        self::assertSame('Corps agent', $rebased->body);
        self::assertTrue($revision->equals($revision->rebase($this->complete(), $this->complete())));
    }

    /**
     * @param \Closure(ArticleContent, RevisableContent): mixed $compare
     */
    #[DataProvider('comparisons')]
    public function testComparingWithAnotherContentTypeIsAProgrammingError(\Closure $compare): void
    {
        $foreign = new class implements RevisableContent {
            public function equals(RevisableContent $other): bool
            {
                return false;
            }

            public function changedFields(RevisableContent $other): array
            {
                return [];
            }

            public function rebase(RevisableContent $oldBase, RevisableContent $newBase): static
            {
                return $this;
            }
        };

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('Un ArticleContent ne se compare pas à un ');
        $compare($this->complete(), $foreign);
    }

    /**
     * @return iterable<string, array{\Closure(ArticleContent, RevisableContent): mixed}>
     */
    public static function comparisons(): iterable
    {
        yield 'equals' => [static fn(ArticleContent $content, RevisableContent $foreign): bool => $content->equals($foreign)];
        yield 'changedFields' => [static fn(ArticleContent $content, RevisableContent $foreign): array => $content->changedFields($foreign)];
        yield 'rebase, ancienne base' => [static fn(ArticleContent $content, RevisableContent $foreign): ArticleContent => $content->rebase($foreign, $content)];
        yield 'rebase, nouvelle base' => [static fn(ArticleContent $content, RevisableContent $foreign): ArticleContent => $content->rebase($content, $foreign)];
    }

    public function testChangedFieldsAreSortedAlphabetically(): void
    {
        $all = ['title' => 'x', 'seoTitle' => 'x', 'slug' => 'x', 'description' => 'x', 'body' => 'x', 'categoryId' => 'x', 'coverMediaId' => 'x', 'coverAlt' => 'x'];

        self::assertSame([], $this->complete()->changedFields($this->complete()));
        self::assertSame(
            ['body', 'categoryId', 'coverAlt', 'coverMediaId', 'description', 'seoTitle', 'slug', 'title'],
            $this->complete()->changedFields($this->complete()->withChanges($all)),
        );
    }
}
