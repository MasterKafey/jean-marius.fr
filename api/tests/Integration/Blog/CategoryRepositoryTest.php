<?php

declare(strict_types=1);

namespace App\Tests\Integration\Blog;

use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryNotFound;
use App\Blog\Domain\InvalidArticle;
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

    public function testArticleCountsCountLiveAndPendingUsesOfAnyStatus(): void
    {
        $tech = $this->newCategory('Technique');
        $craft = $this->newCategory('Métier');
        $proposedOnly = $this->newCategory('Proposée');
        $this->newCategory('Vide');
        $this->draft('brouillon', $tech->id());
        $this->published('en-ligne', $tech->id());
        $moved = $this->published('autre', $craft->id());
        // La révision propose « Proposée » : l'article compte dans les deux, comme pour hasArticles.
        $moved->edit(['categoryId' => $proposedOnly->id()], $moved->version(), $this->agent(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($moved);
        // Une révision qui garde la catégorie en ligne ne compte pas l'article deux fois.
        $sameCategory = $this->published('meme', $tech->id());
        $sameCategory->edit(['title' => 'Autre titre'], $sameCategory->version(), $this->agent(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($sameCategory);

        // assertEquals : l'ordre des clés (GROUP BY) n'est pas garanti ; « Vide » n'y figure pas.
        self::assertEquals([$tech->id() => 3, $craft->id() => 1, $proposedOnly->id() => 1], $this->categories()->articleCounts());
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

    public function testVisibleCountsGroupsVisibleLiveArticlesAndOmitsEmptyCategories(): void
    {
        $tech = $this->newCategory('Technique');
        $craft = $this->newCategory('Métier');
        $scheduledOnly = $this->newCategory('Programmée');
        $this->newCategory('Vide');
        $this->published('visible-1', $tech->id());
        $this->published('visible-2', $tech->id());
        $this->published('programme', $tech->id(), '2026-12-20 08:00:00');
        $this->draft('brouillon', $tech->id());
        $this->published('ailleurs', $craft->id());
        $this->published('plus-tard', $scheduledOnly->id(), '2026-12-20 08:00:00');
        $revised = $this->published('revise', $craft->id());
        // La révision en attente ne déplace pas l'article de sa catégorie en ligne.
        $revised->edit(['categoryId' => $scheduledOnly->id()], $revised->version(), $this->agent(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($revised);

        self::assertEquals([$tech->id() => 2, $craft->id() => 2], $this->categories()->visibleCounts(self::at('2026-12-10 12:00:00')));
        self::assertEquals([$tech->id() => 3, $craft->id() => 2, $scheduledOnly->id() => 1], $this->categories()->visibleCounts(self::at('2026-12-20 08:00:00')));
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

        $this->assertRemovalRefusedAsUsed($proposed);
    }

    public function testCategoryUsedByLiveContentCannotBeDeletedAtDatabaseLevel(): void
    {
        $category = $this->newCategory('Technique');
        $this->draft('brouillon', $category->id());

        $this->assertRemovalRefusedAsUsed($category);
    }

    /**
     * La clé étrangère (ON DELETE RESTRICT) tranche la course « suppression
     * contre classement » : refus métier 422, pas une panne.
     */
    private function assertRemovalRefusedAsUsed(Category $category): void
    {
        try {
            $this->categories()->remove($category);
            self::fail('Suppression d\'une catégorie utilisée acceptée.');
        } catch (InvalidArticle $exception) {
            self::assertSame([['field' => 'name', 'message' => 'Cette catégorie contient des articles.']], $exception->violations);
        }
    }
}
