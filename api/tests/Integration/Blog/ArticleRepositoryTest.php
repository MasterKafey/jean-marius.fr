<?php

declare(strict_types=1);

namespace App\Tests\Integration\Blog;

use App\Blog\Domain\Article;
use App\Blog\Domain\ArticleNotFound;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Shared\Domain\Revision\EditOutcome;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Revision\PendingRevision;
use App\Shared\Domain\Slug;
use App\Shared\Domain\Revision\StaleVersion;
use App\Blog\Infrastructure\Doctrine\DoctrineArticleRepository;
use App\Shared\Domain\ActorRole;
use Doctrine\Common\EventManager;
use Doctrine\ORM\EntityManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class ArticleRepositoryTest extends KernelTestCase
{
    use BlogFixtures;

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testRoundTripKeepsLiveContentAndPendingRevision(): void
    {
        $tech = $this->newCategory('Technique');
        $craft = $this->newCategory('Métier');
        $article = $this->published('premier-article', $tech->id());
        $live = $article->content();
        $article->edit(['title' => 'Titre proposé', 'slug' => 'titre-propose', 'categoryId' => $craft->id(), 'coverMediaId' => null, 'coverAlt' => null], $article->version(), $this->agent(), false, self::at('2026-12-03 09:30:00'));
        $this->articles()->save($article);
        $this->entityManager()->clear();

        $reloaded = $this->articles()->get($article->id());

        self::assertNotSame($article, $reloaded);
        self::assertSame(PublicationStatus::Published, $reloaded->status());
        self::assertEquals(self::at('2026-12-02 08:00:00'), $reloaded->publishedAt());
        self::assertSame($article->version(), $reloaded->version());
        self::assertTrue($live->equals($reloaded->content()));
        self::assertSame('Titre SEO', $reloaded->content()->seoTitle);
        self::assertSame($live->coverMediaId, $reloaded->content()->coverMediaId);
        self::assertSame("# Corps\n\nDu texte.", $reloaded->content()->body);
        self::assertSame([], $reloaded->formerSlugs());

        $revision = $reloaded->pendingRevision();
        self::assertInstanceOf(PendingRevision::class, $revision);
        self::assertSame('Titre proposé', $revision->content->title);
        self::assertSame('titre-propose', $revision->content->slug->value);
        self::assertSame($craft->id(), $revision->content->categoryId);
        self::assertNull($revision->content->coverMediaId);
        self::assertNull($revision->content->coverAlt);
        self::assertSame('Titre SEO', $revision->content->seoTitle);
        self::assertSame($this->agent()->accountId, $revision->authorId);
        self::assertSame(ActorRole::Agent, $revision->authorRole);
        self::assertEquals(self::at('2026-12-03 09:30:00'), $revision->createdAt);
    }

    public function testRoundTripKeepsFormerSlugsInOrder(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->published('slug-un', $category->id());
        $article->edit(['slug' => 'slug-deux'], $article->version(), $this->owner(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($article);
        $article->edit(['slug' => 'slug-trois'], $article->version(), $this->owner(), false, self::at('2026-12-03 10:00:00'));
        $this->articles()->save($article);
        $this->entityManager()->clear();

        $reloaded = $this->articles()->get($article->id());

        self::assertSame('slug-trois', $reloaded->content()->slug->value);
        self::assertSame(['slug-un', 'slug-deux'], $reloaded->formerSlugs());
    }

    public function testGetUnknownArticleThrowsArticleNotFound(): void
    {
        $this->expectException(ArticleNotFound::class);

        $this->articles()->get(Uuid::v7()->toRfc4122());
    }

    public function testGetWithMalformedIdThrowsArticleNotFound(): void
    {
        $this->expectException(ArticleNotFound::class);

        $this->articles()->get('pas-un-uuid');
    }

    public function testConcurrentSaveWithOldVersionThrowsStaleVersion(): void
    {
        $category = $this->newCategory('Technique');
        $id = $this->draft('brouillon', $category->id())->id();
        $this->entityManager()->clear();
        $first = $this->articles();
        $second = $this->secondRepository();

        $mine = $first->get($id);
        $theirs = $second->get($id);
        $theirs->edit(['title' => 'Leur titre'], 1, $this->agent(), false, self::at('2026-12-03 09:00:00'));
        $second->save($theirs);
        $mine->edit(['title' => 'Mon titre'], 1, $this->owner(), false, self::at('2026-12-03 09:01:00'));

        try {
            $first->save($mine);
            self::fail('StaleVersion attendue.');
        } catch (StaleVersion $exception) {
            self::assertSame('Le contenu a été modifié entre-temps. Rechargez la page.', $exception->getMessage());
        }
        self::assertSame('Leur titre', $this->entityManager()->getConnection()->fetchOne('SELECT title FROM articles WHERE id = ?', [$id]));
    }

    public function testConcurrentRevisionSaveWithOldVersionThrowsStaleVersion(): void
    {
        $category = $this->newCategory('Technique');
        $id = $this->published('en-ligne', $category->id())->id();
        $this->entityManager()->clear();
        $first = $this->articles();
        $second = $this->secondRepository();

        $mine = $first->get($id);
        $theirs = $second->get($id);
        $theirs->edit(['title' => 'Leur révision'], 2, $this->agent(), false, self::at('2026-12-03 09:00:00'));
        $second->save($theirs);
        $mine->edit(['title' => 'Ma révision'], 2, $this->agent(), false, self::at('2026-12-03 09:01:00'));

        try {
            $first->save($mine);
            self::fail('StaleVersion attendue.');
        } catch (StaleVersion) {
        }
        self::assertSame('Leur révision', $this->entityManager()->getConnection()->fetchOne('SELECT title FROM article_revisions WHERE article_id = ?', [$id]));
    }

    public function testSavingOnlyARevisionBumpsTheVersion(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->published('en-ligne', $category->id());
        $before = $article->version();

        self::assertSame(EditOutcome::RevisionSaved, $article->edit(['title' => 'Révision 1'], $before, $this->agent(), false, self::at('2026-12-03 09:00:00')));
        $this->articles()->save($article);

        self::assertSame($before + 1, $article->version());
        self::assertSame($before + 1, $this->storedVersion($article));

        // Une révision remplacée change encore la version : Jean valide ce qu'il a vu.
        $article->edit(['title' => 'Révision 2'], $before + 1, $this->agent(), false, self::at('2026-12-03 09:05:00'));
        $this->articles()->save($article);

        self::assertSame($before + 2, $article->version());
        self::assertSame($before + 2, $this->storedVersion($article));
        $this->entityManager()->clear();
        self::assertSame($before + 2, $this->articles()->get($article->id())->version());
    }

    public function testWithdrawingARevisionBumpsTheVersion(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->published('en-ligne', $category->id());
        $article->edit(['title' => 'Révision'], $article->version(), $this->agent(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($article);
        $before = $article->version();

        $article->edit(['title' => 'Un titre'], $before, $this->agent(), false, self::at('2026-12-03 09:05:00'));
        self::assertNull($article->pendingRevision());
        $this->articles()->save($article);

        self::assertSame($before + 1, $article->version());
        self::assertSame($before + 1, $this->storedVersion($article));
        self::assertFalse($this->entityManager()->getConnection()->fetchOne('SELECT 1 FROM article_revisions WHERE article_id = ?', [$article->id()]));
    }

    public function testRejectingARevisionBumpsTheVersion(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->published('en-ligne', $category->id());
        $article->edit(['title' => 'Révision'], $article->version(), $this->agent(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($article);
        $before = $article->version();

        $article->rejectRevision($before, $this->owner(), self::at('2026-12-03 10:00:00'));
        $this->articles()->save($article);

        self::assertSame($before + 1, $this->storedVersion($article));
        $this->entityManager()->clear();
        self::assertNull($this->articles()->get($article->id())->pendingRevision());
    }

    public function testApprovingBumpsTheVersion(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->published('ancien-slug', $category->id());
        $article->edit(['title' => 'Titre validé', 'slug' => 'nouveau-slug'], $article->version(), $this->agent(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($article);
        $before = $article->version();

        $article->approveRevision($before, $this->owner(), self::at('2026-12-03 10:00:00'));
        $this->articles()->save($article);

        self::assertSame($before + 1, $article->version());
        self::assertSame($before + 1, $this->storedVersion($article));
        $this->entityManager()->clear();
        $reloaded = $this->articles()->get($article->id());
        self::assertSame('Titre validé', $reloaded->content()->title);
        self::assertSame('nouveau-slug', $reloaded->content()->slug->value);
        self::assertSame(['ancien-slug'], $reloaded->formerSlugs());
        self::assertNull($reloaded->pendingRevision());
    }

    public function testSavingWithoutChangeKeepsTheVersion(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->published('en-ligne', $category->id());
        $article->edit(['title' => 'Révision'], $article->version(), $this->agent(), false, self::at('2026-12-03 09:00:00.123456'));
        $this->articles()->save($article);
        $before = $article->version();

        $this->articles()->save($article);
        $this->entityManager()->clear();
        $reloaded = $this->articles()->get($article->id());
        $this->articles()->save($reloaded);

        self::assertSame($before, $this->storedVersion($article));
        self::assertSame($before, $reloaded->version());
    }

    public function testFindVisibleExcludesScheduledDraftAndUnpublished(): void
    {
        $category = $this->newCategory('Technique');
        $visible = $this->published('visible', $category->id(), '2026-12-02 08:00:00');
        $this->published('programme', $category->id(), '2026-12-20 08:00:00');
        $this->draft('brouillon', $category->id());
        $inReview = $this->draft('en-relecture', $category->id());
        $inReview->submitForReview($this->owner(), self::at('2026-12-02 09:00:00'));
        $this->articles()->save($inReview);
        $unpublished = $this->published('depublie', $category->id());
        $unpublished->unpublish($this->owner(), self::at('2026-12-03 09:00:00'));
        $this->articles()->save($unpublished);

        $result = $this->articles()->findVisible(self::at('2026-12-10 12:00:00'), null, 1, 10);

        self::assertSame(1, $result['total']);
        self::assertSame([$visible->id()], $this->ids($result['items']));

        $later = $this->articles()->findVisible(self::at('2026-12-20 08:00:00'), null, 1, 10);
        self::assertSame(2, $later['total']);
    }

    public function testFindVisibleOrdersByPublishedAtDescAndPaginates(): void
    {
        $category = $this->newCategory('Technique');
        $expected = [];
        for ($day = 1; $day <= 12; ++$day) {
            $article = $this->published(\sprintf('article-%d', $day), $category->id(), \sprintf('2026-11-%02d 08:00:00', $day));
            array_unshift($expected, $article->id());
        }
        $now = self::at('2026-12-10 12:00:00');

        $first = $this->articles()->findVisible($now, null, 1, 10);
        $second = $this->articles()->findVisible($now, null, 2, 10);

        self::assertSame(12, $first['total']);
        self::assertSame(12, $second['total']);
        self::assertSame(\array_slice($expected, 0, 10), $this->ids($first['items']));
        self::assertSame(\array_slice($expected, 10), $this->ids($second['items']));
    }

    public function testFindVisibleBreaksPublishedAtTiesByIdDesc(): void
    {
        $category = $this->newCategory('Technique');
        $older = $this->published('meme-date-a', $category->id(), '2026-12-02 08:00:00');
        $newer = $this->published('meme-date-b', $category->id(), '2026-12-02 08:00:00');

        $result = $this->articles()->findVisible(self::at('2026-12-10 12:00:00'), null, 1, 10);

        self::assertSame([$newer->id(), $older->id()], $this->ids($result['items']));
    }

    public function testFindVisibleFiltersByCategory(): void
    {
        $tech = $this->newCategory('Technique');
        $craft = $this->newCategory('Métier');
        $inTech = $this->published('technique', $tech->id());
        $this->published('metier', $craft->id());

        $result = $this->articles()->findVisible(self::at('2026-12-10 12:00:00'), $tech->id(), 1, 10);

        self::assertSame(1, $result['total']);
        self::assertSame([$inTech->id()], $this->ids($result['items']));
    }

    public function testFindVisibleBySlugResolvesFormerSlug(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->published('ancien-slug', $category->id());
        $article->edit(['slug' => 'nouveau-slug'], $article->version(), $this->owner(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($article);
        $article->edit(['slug' => 'slug-propose'], $article->version(), $this->agent(), false, self::at('2026-12-03 10:00:00'));
        $this->articles()->save($article);
        $this->entityManager()->clear();
        $now = self::at('2026-12-10 12:00:00');

        self::assertSame($article->id(), $this->articles()->findVisibleBySlug('nouveau-slug', $now)?->id());
        self::assertSame($article->id(), $this->articles()->findVisibleBySlug('ancien-slug', $now)?->id());
        self::assertNull($this->articles()->findVisibleBySlug('slug-propose', $now));
        self::assertNull($this->articles()->findVisibleBySlug('inconnu', $now));
        self::assertNull($this->articles()->findVisibleBySlug('ancien-slug', self::at('2026-12-01 12:00:00')));
    }

    public function testFindVisibleBySlugIgnoresInvisibleArticles(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->published('ancien-slug', $category->id());
        $article->edit(['slug' => 'nouveau-slug'], $article->version(), $this->owner(), false, self::at('2026-12-03 09:00:00'));
        $article->unpublish($this->owner(), self::at('2026-12-03 10:00:00'));
        $this->articles()->save($article);
        $this->draft('brouillon', $category->id());
        $now = self::at('2026-12-10 12:00:00');

        self::assertNull($this->articles()->findVisibleBySlug('nouveau-slug', $now));
        self::assertNull($this->articles()->findVisibleBySlug('ancien-slug', $now));
        self::assertNull($this->articles()->findVisibleBySlug('brouillon', $now));
    }

    public function testSlugTakenIncludesFormerAndPendingSlugs(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->published('ancien-slug', $category->id());
        $article->edit(['slug' => 'slug-en-ligne'], $article->version(), $this->owner(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($article);
        $article->edit(['slug' => 'slug-propose'], $article->version(), $this->agent(), false, self::at('2026-12-03 10:00:00'));
        $this->articles()->save($article);
        $other = Uuid::v7()->toRfc4122();

        foreach (['slug-en-ligne', 'ancien-slug', 'slug-propose'] as $slug) {
            self::assertTrue($this->articles()->slugTaken(Slug::fromString($slug), null), $slug);
            self::assertTrue($this->articles()->slugTaken(Slug::fromString($slug), $other), $slug);
            self::assertFalse($this->articles()->slugTaken(Slug::fromString($slug), $article->id()), $slug);
        }
        self::assertFalse($this->articles()->slugTaken(Slug::fromString('libre'), null));
    }

    public function testRevisionSlugIsReservedBySlugTaken(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->published('en-ligne', $category->id());
        $article->edit(['slug' => 'reserve'], $article->version(), $this->agent(), false, self::at('2026-12-03 10:00:00'));
        $this->articles()->save($article);

        self::assertTrue($this->articles()->slugTaken(Slug::fromString('reserve'), Uuid::v7()->toRfc4122()));
    }

    public function testDuplicateLiveSlugIsReportedAsSlugAlreadyUsed(): void
    {
        $category = $this->newCategory('Technique');
        $this->draft('doublon', $category->id());
        $article = Article::create(Uuid::v7()->toRfc4122(), $this->content('doublon', $category->id()), $this->owner(), self::at('2026-12-01 10:00:00'));

        try {
            $this->articles()->save($article);
            self::fail('InvalidArticle attendue.');
        } catch (InvalidArticle $exception) {
            self::assertSame([['field' => 'slug', 'message' => 'Ce slug est déjà utilisé.']], $exception->violations);
        }
    }

    public function testRemovingAnArticleFreesItsSlugs(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->published('ancien-slug', $category->id());
        $article->edit(['slug' => 'slug-en-ligne'], $article->version(), $this->owner(), false, self::at('2026-12-03 09:00:00'));
        $this->articles()->save($article);
        $article->edit(['slug' => 'slug-propose'], $article->version(), $this->agent(), false, self::at('2026-12-03 10:00:00'));
        $this->articles()->save($article);
        $article->unpublish($this->owner(), self::at('2026-12-04 09:00:00'));
        $this->articles()->save($article);

        $this->articles()->remove($article);

        foreach (['slug-en-ligne', 'ancien-slug', 'slug-propose'] as $slug) {
            self::assertFalse($this->articles()->slugTaken(Slug::fromString($slug), null), $slug);
        }
        $this->expectException(ArticleNotFound::class);
        $this->articles()->get($article->id());
    }

    public function testRemovingAStaleArticleThrowsStaleVersionAndKeepsIt(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->draft('brouillon', $category->id());
        // Modification concurrente : la ligne n'est plus à la version chargée.
        $this->entityManager()->getConnection()->executeStatement('UPDATE articles SET version = version + 1 WHERE id = ?', [$article->id()]);

        try {
            $this->articles()->remove($article);
            self::fail('Suppression d\'un article modifié entre-temps acceptée.');
        } catch (StaleVersion) {
        }

        self::assertSame(2, $this->storedVersion($article));
    }

    public function testRemovedArticleIsNoLongerManaged(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->draft('brouillon', $category->id());

        $this->articles()->remove($article);
        $this->entityManager()->flush();

        self::assertFalse($this->entityManager()->contains($article));
        self::assertFalse($this->entityManager()->getConnection()->fetchOne('SELECT 1 FROM articles WHERE id = ?', [$article->id()]));
    }

    public function testCreatedAndUpdatedDatesRoundTrip(): void
    {
        $category = $this->newCategory('Technique');
        $article = $this->published('dates', $category->id());
        $this->entityManager()->clear();

        $reloaded = $this->articles()->get($article->id());

        self::assertEquals(self::at('2026-12-01 10:00:00'), $reloaded->createdAt());
        self::assertEquals(self::at('2026-12-02 08:00:00'), $reloaded->updatedAt());
    }

    public function testFindForAdminFiltersByStatusNewestFirst(): void
    {
        $category = $this->newCategory('Technique');
        $first = $this->draft('premier', $category->id());
        $second = $this->published('deuxieme', $category->id());
        $third = $this->draft('troisieme', $category->id());

        self::assertSame([$third->id(), $second->id(), $first->id()], $this->ids($this->articles()->findForAdmin(null)));
        self::assertSame([$third->id(), $first->id()], $this->ids($this->articles()->findForAdmin(PublicationStatus::Draft)));
        self::assertSame([$second->id()], $this->ids($this->articles()->findForAdmin(PublicationStatus::Published)));
        self::assertSame([], $this->articles()->findForAdmin(PublicationStatus::Unpublished));
    }

    /**
     * Second EntityManager sur la même connexion : il a sa propre unité de
     * travail, comme une seconde requête HTTP concurrente.
     */
    private function secondRepository(): DoctrineArticleRepository
    {
        $entityManager = $this->entityManager();
        $events = $entityManager->getEventManager();
        self::assertInstanceOf(EventManager::class, $events);

        return new DoctrineArticleRepository(new EntityManager($entityManager->getConnection(), $entityManager->getConfiguration(), $events));
    }

    /**
     * @param list<Article> $articles
     *
     * @return list<string>
     */
    private function ids(array $articles): array
    {
        return array_map(static fn(Article $article): string => $article->id(), $articles);
    }
}
