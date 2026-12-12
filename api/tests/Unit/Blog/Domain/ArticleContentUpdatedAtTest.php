<?php

declare(strict_types=1);

namespace App\Tests\Unit\Blog\Domain;

use App\Blog\Domain\Article;
use App\Blog\Domain\ArticleContent;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Slug;
use PHPUnit\Framework\TestCase;

/**
 * contentUpdatedAt ne bouge que si ce que le public voit change.
 */
final class ArticleContentUpdatedAtTest extends TestCase
{
    private \DateTimeImmutable $t0;
    private Actor $owner;
    private Actor $agent;

    protected function setUp(): void
    {
        $this->t0 = new \DateTimeImmutable('2026-12-10 15:00:00', new \DateTimeZone('Europe/Paris'));
        $this->owner = new Actor('owner-1', ActorRole::Owner);
        $this->agent = new Actor('agent-1', ActorRole::Agent);
    }

    private function at(int $hours): \DateTimeImmutable
    {
        return $this->t0->modify(\sprintf('+%d hours', $hours));
    }

    private function draft(): Article
    {
        return Article::create('art-1', new ArticleContent('Mon titre', Slug::fromString('mon-titre'), null, 'Une description', 'Un corps', 'cat-1'), $this->agent, $this->t0);
    }

    private function published(): Article
    {
        $article = $this->draft();
        $article->publish($this->owner, false, null, $this->at(1));

        return $article;
    }

    public function testStartsAtCreation(): void
    {
        self::assertEquals($this->t0, $this->draft()->contentUpdatedAt());
    }

    public function testDraftEditsAndReviewTransitionsDoNotMoveIt(): void
    {
        $article = $this->draft();

        $article->edit(['title' => 'Autre titre'], 1, $this->owner, false, $this->at(1));
        $article->submitForReview($this->agent, $this->at(2));
        $article->backToDraft($this->owner, $this->at(3));

        self::assertEquals($this->t0, $article->contentUpdatedAt());
        self::assertEquals($this->at(3), $article->updatedAt());
    }

    public function testPublishMovesIt(): void
    {
        self::assertEquals($this->at(1), $this->published()->contentUpdatedAt());
    }

    public function testProposedAndRejectedRevisionsDoNotMoveIt(): void
    {
        $article = $this->published();

        $article->edit(['title' => 'Titre révisé'], 1, $this->agent, false, $this->at(2));
        self::assertEquals($this->at(1), $article->contentUpdatedAt());

        $article->rejectRevision(1, $this->owner, $this->at(3));
        self::assertEquals($this->at(1), $article->contentUpdatedAt());
        self::assertEquals($this->at(3), $article->updatedAt());
    }

    public function testApprovingARevisionMovesIt(): void
    {
        $article = $this->published();
        $article->edit(['title' => 'Titre révisé', 'slug' => 'titre-revise'], 1, $this->agent, false, $this->at(2));

        $article->approveRevision(1, $this->owner, $this->at(3));

        self::assertEquals($this->at(3), $article->contentUpdatedAt());
    }

    public function testDirectEditOfPublishedContentMovesIt(): void
    {
        $article = $this->published();

        $article->edit(['slug' => 'nouveau-slug'], 1, $this->owner, false, $this->at(4));

        self::assertEquals($this->at(4), $article->contentUpdatedAt());
    }

    public function testUnpublishMovesItAndEditingAnUnpublishedArticleDoesNot(): void
    {
        $article = $this->published();

        $article->unpublish($this->owner, $this->at(5));
        self::assertEquals($this->at(5), $article->contentUpdatedAt());

        $article->edit(['title' => 'Hors ligne'], 1, $this->owner, false, $this->at(6));
        self::assertEquals($this->at(5), $article->contentUpdatedAt());
    }
}
