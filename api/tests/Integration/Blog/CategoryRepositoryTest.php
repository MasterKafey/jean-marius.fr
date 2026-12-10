<?php

declare(strict_types=1);

namespace App\Tests\Integration\Blog;

use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryNotFound;
use App\Blog\Domain\InvalidArticle;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class CategoryRepositoryTest extends KernelTestCase
{
    use BlogFixtures;

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testRoundTripAndLookups(): void
    {
        $tech = $this->newCategory('Technique');
        $craft = $this->newCategory('Métier');
        $craft->rename('Le métier', $this->owner(), self::at('2026-12-02 09:00:00'));
        $this->categories()->save($craft);
        $this->entityManager()->clear();

        $reloaded = $this->categories()->get($craft->id());

        self::assertSame('Le métier', $reloaded->name());
        self::assertSame('metier', $reloaded->slug()->value);
        self::assertSame($tech->id(), $this->categories()->findBySlug('technique')?->id());
        self::assertNull($this->categories()->findBySlug('inconnue'));
        self::assertSame([$craft->id(), $tech->id()], array_map(static fn(Category $category): string => $category->id(), $this->categories()->all()));
    }

    public function testGetUnknownCategoryThrowsCategoryNotFound(): void
    {
        $this->expectException(CategoryNotFound::class);

        $this->categories()->get(Uuid::v7()->toRfc4122());
    }

    public function testGetWithMalformedIdThrowsCategoryNotFound(): void
    {
        $this->expectException(CategoryNotFound::class);

        $this->categories()->get('pas-un-uuid');
    }

    public function testSavingASecondCategoryWithTheSameSlugIsRefused(): void
    {
        $this->newCategory('Technique');
        $twin = Category::create(Uuid::v7()->toRfc4122(), 'technique', $this->owner(), self::at('2026-12-02 09:00:00'));

        try {
            $this->categories()->save($twin);
            self::fail('Deux catégories de même slug acceptées.');
        } catch (InvalidArticle $exception) {
            self::assertSame([['field' => 'name', 'message' => 'Cette catégorie existe déjà.']], $exception->violations);
        }
    }

    public function testArticleCountsCountLiveContentOfAnyStatus(): void
    {
        $tech = $this->newCategory('Technique');
        $craft = $this->newCategory('Métier');
        $empty = $this->newCategory('Vide');
        $this->draft('brouillon', $tech->id());
        $this->published('en-ligne', $tech->id());
        $proposed = $this->published('autre', $craft->id());
        // Une révision en attente ne compte pas : le contenu en ligne reste dans « Métier ».
        $proposed->edit(['categoryId' => $empty->id()], $proposed->version(), $this->agent(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($proposed);

        // assertEquals : l'ordre des clés (GROUP BY) n'est pas garanti.
        self::assertEquals([$tech->id() => 2, $craft->id() => 1], $this->categories()->articleCounts());
    }

    public function testRemoveDeletesAnUnusedCategory(): void
    {
        $category = $this->newCategory('Technique');

        $this->categories()->remove($category);

        self::assertSame([], $this->categories()->all());
    }

    public function testCountVisibleArticlesUsesTheVisibilityRule(): void
    {
        $tech = $this->newCategory('Technique');
        $craft = $this->newCategory('Métier');
        $this->published('visible-1', $tech->id());
        $this->published('visible-2', $tech->id());
        $this->published('programme', $tech->id(), '2026-12-20 08:00:00');
        $this->draft('brouillon', $tech->id());
        $this->published('ailleurs', $craft->id());

        self::assertSame(2, $this->categories()->countVisibleArticles($tech->id(), self::at('2026-12-10 12:00:00')));
        self::assertSame(3, $this->categories()->countVisibleArticles($tech->id(), self::at('2026-12-20 08:00:00')));
        self::assertSame(0, $this->categories()->countVisibleArticles('pas-un-uuid', self::at('2026-12-10 12:00:00')));
    }

    public function testHasArticlesCountsAnyStatusAndPendingRevisions(): void
    {
        $empty = $this->newCategory('Vide');
        $drafts = $this->newCategory('Brouillons');
        $revisions = $this->newCategory('Révisions');
        $this->draft('brouillon', $drafts->id());
        $article = $this->published('en-ligne', $drafts->id());
        $article->edit(['categoryId' => $revisions->id()], $article->version(), $this->agent(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($article);

        self::assertFalse($this->categories()->hasArticles($empty->id()));
        self::assertTrue($this->categories()->hasArticles($drafts->id()));
        self::assertTrue($this->categories()->hasArticles($revisions->id()));
        self::assertFalse($this->categories()->hasArticles('pas-un-uuid'));
    }

    public function testCategoryUsedByPendingRevisionCannotBeDeletedAtDatabaseLevel(): void
    {
        $live = $this->newCategory('En ligne');
        $proposed = $this->newCategory('Proposée');
        $article = $this->published('en-ligne', $live->id());
        $article->edit(['categoryId' => $proposed->id()], $article->version(), $this->agent(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($article);

        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->categories()->remove($proposed);
    }

    public function testCategoryUsedByLiveContentCannotBeDeletedAtDatabaseLevel(): void
    {
        $category = $this->newCategory('Technique');
        $this->draft('brouillon', $category->id());

        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->categories()->remove($category);
    }
}
