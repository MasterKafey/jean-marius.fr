<?php

declare(strict_types=1);

namespace App\Tests\Unit\Blog\Domain;

use App\Blog\Domain\Article;
use App\Blog\Domain\ArticleContent;
use App\Blog\Domain\ArticleEvent;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Slug;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\AuditableEvent;
use App\Shared\Domain\Forbidden;
use PHPUnit\Framework\TestCase;

final class ArticleLifecycleTest extends TestCase
{
    private \DateTimeImmutable $now;
    private Actor $owner;
    private Actor $agent;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-10 15:00:00', new \DateTimeZone('Europe/Paris'));
        $this->owner = new Actor('owner-1', ActorRole::Owner);
        $this->agent = new Actor('agent-1', ActorRole::Agent);
    }

    private function complete(): ArticleContent
    {
        return new ArticleContent('Mon titre', Slug::fromString('mon-titre'), null, 'Une description', 'Un corps', 'cat-1');
    }

    private function draft(?ArticleContent $content = null): Article
    {
        $article = Article::create('art-1', $content ?? $this->complete(), $this->agent, $this->now);
        $article->pullEvents();

        return $article;
    }

    private function published(): Article
    {
        $article = $this->draft();
        $article->publish($this->owner, false, null, $this->now);
        $article->pullEvents();

        return $article;
    }

    public function testCreateStartsAsDraftAtVersionOne(): void
    {
        $article = Article::create('art-1', $this->complete(), $this->agent, $this->now);

        self::assertSame('art-1', $article->id());
        self::assertSame(PublicationStatus::Draft, $article->status());
        self::assertSame(1, $article->version());
        self::assertNull($article->publishedAt());
        self::assertSame([], $article->formerSlugs());
        self::assertSame('mon-titre', $article->content()->slug->value);
    }

    public function testCreateAcceptsIncompleteDraftButRefusesInvalidContent(): void
    {
        $incomplete = new ArticleContent('Titre', Slug::fromString('titre'));
        self::assertSame(PublicationStatus::Draft, Article::create('a', $incomplete, $this->agent, $this->now)->status());

        $this->expectException(InvalidArticle::class);
        Article::create('a', new ArticleContent('', Slug::fromString('titre')), $this->agent, $this->now);
    }

    public function testAgentCannotPublishWhenSettingIsOff(): void
    {
        $article = $this->draft();

        $this->expectException(Forbidden::class);
        $article->publish($this->agent, false, null, $this->now);
    }

    public function testAgentCannotPublishBeforeCheckingCompleteness(): void
    {
        $article = $this->draft(new ArticleContent('Titre', Slug::fromString('titre')));

        $this->expectException(Forbidden::class);
        $article->publish($this->agent, false, null, $this->now);
    }

    public function testAgentCanPublishWhenSettingIsOn(): void
    {
        $article = $this->draft();

        $article->publish($this->agent, true, null, $this->now);

        self::assertSame(PublicationStatus::Published, $article->status());
        self::assertEquals($this->now, $article->publishedAt());
    }

    public function testOwnerPublishesWithFutureDateIsScheduled(): void
    {
        $article = $this->draft();
        $future = $this->now->modify('+1 day');

        $article->publish($this->owner, false, $future, $this->now);

        self::assertSame(PublicationStatus::Published, $article->status());
        self::assertFalse($article->isVisibleAt($future->modify('-1 minute')));
        self::assertTrue($article->isVisibleAt($future));
        self::assertTrue($article->isVisibleAt($future->modify('+1 minute')));
    }

    public function testPublishWithPastDateBackdates(): void
    {
        $article = $this->draft();
        $past = $this->now->modify('-2 years');

        $article->publish($this->owner, false, $past, $this->now);

        self::assertEquals($past, $article->publishedAt());
        self::assertTrue($article->isVisibleAt($this->now));
    }

    public function testNonPublishedArticleIsNeverVisible(): void
    {
        self::assertFalse($this->draft()->isVisibleAt($this->now->modify('+10 years')));
    }

    public function testPublishIncompleteArticleFails(): void
    {
        $article = $this->draft(new ArticleContent('Titre', Slug::fromString('titre'), null, '', '', null, 'media-1'));

        try {
            $article->publish($this->owner, false, null, $this->now);
            self::fail('InvalidArticle attendue.');
        } catch (InvalidArticle $e) {
            self::assertSame(
                ['description', 'body', 'categoryId', 'coverAlt'],
                array_column($e->violations, 'field'),
            );
        }
        self::assertSame(PublicationStatus::Draft, $article->status());
        self::assertSame([], $article->pullEvents());
    }

    public function testSubmitForReviewRequiresCompleteArticle(): void
    {
        $article = $this->draft(new ArticleContent('Titre', Slug::fromString('titre')));

        $this->expectException(InvalidArticle::class);
        $article->submitForReview($this->agent, $this->now);
    }

    public function testSubmitForReviewThenBackToDraft(): void
    {
        $article = $this->draft();

        $article->submitForReview($this->agent, $this->now);
        self::assertSame(PublicationStatus::InReview, $article->status());

        $article->backToDraft($this->owner, $this->now);
        self::assertSame(PublicationStatus::Draft, $article->status());
    }

    public function testPublishFromReviewKeepsFirstPublicationDateAfterUnpublish(): void
    {
        $article = $this->draft();
        $article->submitForReview($this->agent, $this->now);
        $first = $this->now->modify('-1 day');
        $article->publish($this->owner, false, $first, $this->now);
        $article->unpublish($this->owner, $this->now);

        self::assertSame(PublicationStatus::Unpublished, $article->status());
        self::assertFalse($article->isVisibleAt($this->now));

        $article->publish($this->owner, false, null, $this->now->modify('+1 hour'));

        self::assertEquals($first, $article->publishedAt());
        self::assertSame(PublicationStatus::Published, $article->status());
    }

    public function testRepublishWithExplicitDateOverridesPreviousOne(): void
    {
        $article = $this->published();
        $article->unpublish($this->owner, $this->now);
        $new = $this->now->modify('+3 days');

        $article->publish($this->owner, false, $new, $this->now);

        self::assertEquals($new, $article->publishedAt());
    }

    public function testOnlyOwnerUnpublishes(): void
    {
        $article = $this->published();

        try {
            $article->unpublish($this->agent, $this->now);
            self::fail('Forbidden attendue.');
        } catch (Forbidden) {
            self::assertSame(PublicationStatus::Published, $article->status());
        }

        $article->unpublish($this->owner, $this->now);
        self::assertSame(PublicationStatus::Unpublished, $article->status());
    }

    public function testBackToDraftFromUnpublishedIsRefused(): void
    {
        $article = $this->published();
        $article->unpublish($this->owner, $this->now);
        $article->pullEvents();

        $this->assertRefused(fn(Article $a) => $a->backToDraft($this->owner, $this->now), $article);
    }

    public function testAgentCannotRepublishUnpublishedArticle(): void
    {
        $article = $this->published();
        $article->unpublish($this->owner, $this->now);

        try {
            $article->publish($this->agent, true, null, $this->now);
            self::fail('Forbidden attendue.');
        } catch (Forbidden $e) {
            self::assertSame('Action réservée au compte de Jean.', $e->getMessage());
        }
        self::assertSame(PublicationStatus::Unpublished, $article->status());
    }

    public function testRepublishIgnoresPreviousDateInTheFuture(): void
    {
        $article = $this->draft();
        $article->publish($this->owner, false, $this->now->modify('+1 week'), $this->now);
        $article->unpublish($this->owner, $this->now);

        $article->publish($this->owner, false, null, $this->now);

        self::assertEquals($this->now, $article->publishedAt());
    }

    public function testRepublishReusesPreviousDateEqualToNow(): void
    {
        $article = $this->draft();
        $article->publish($this->owner, false, $this->now, $this->now);
        $article->unpublish($this->owner, $this->now);

        $article->publish($this->owner, false, null, $this->now);

        self::assertEquals($this->now, $article->publishedAt());
        self::assertSame(PublicationStatus::Published, $article->status());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function transitionTable(): iterable
    {
        $ok = 'ok';
        $bad = 'illegal';
        $owner = 'Action réservée au compte de Jean.';
        $noPublish = "L'agent n'a pas le droit de publier directement.";
        $table = [
            'draft' => ['submit' => $ok, 'back' => $bad, 'publishOwner' => $ok, 'publishAgent' => $ok, 'publishAgentOff' => $noPublish, 'unpublishOwner' => $bad, 'unpublishAgent' => $owner],
            'in_review' => ['submit' => $bad, 'back' => $ok, 'publishOwner' => $ok, 'publishAgent' => $ok, 'publishAgentOff' => $noPublish, 'unpublishOwner' => $bad, 'unpublishAgent' => $owner],
            'published' => ['submit' => $bad, 'back' => $bad, 'publishOwner' => $bad, 'publishAgent' => $bad, 'publishAgentOff' => $noPublish, 'unpublishOwner' => $ok, 'unpublishAgent' => $owner],
            'unpublished' => ['submit' => $bad, 'back' => $bad, 'publishOwner' => $ok, 'publishAgent' => $owner, 'publishAgentOff' => $noPublish, 'unpublishOwner' => $bad, 'unpublishAgent' => $owner],
        ];
        foreach ($table as $status => $actions) {
            foreach ($actions as $action => $expected) {
                yield $status . ' / ' . $action => [$status, $action, $expected];
            }
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('transitionTable')]
    public function testTransitionTable(string $status, string $action, string $expected): void
    {
        $article = $this->inStatus($status);
        $before = $article->status();
        $call = match ($action) {
            default => throw new \LogicException('Action inconnue : ' . $action),
            'submit' => fn() => $article->submitForReview($this->agent, $this->now),
            'back' => fn() => $article->backToDraft($this->owner, $this->now),
            'publishOwner' => fn() => $article->publish($this->owner, false, null, $this->now),
            'publishAgent' => fn() => $article->publish($this->agent, true, null, $this->now),
            'publishAgentOff' => fn() => $article->publish($this->agent, false, null, $this->now),
            'unpublishOwner' => fn() => $article->unpublish($this->owner, $this->now),
            'unpublishAgent' => fn() => $article->unpublish($this->agent, $this->now),
        };

        if ('ok' === $expected) {
            $call();
            self::assertNotSame($before, $article->status());
            self::assertCount(1, $article->pullEvents());

            return;
        }
        try {
            $call();
            self::fail('Exception attendue.');
        } catch (InvalidArticle $e) {
            self::assertSame('illegal', $expected);
            self::assertSame('status', $e->violations[0]['field']);
        } catch (Forbidden $e) {
            self::assertSame($expected, $e->getMessage());
        }
        self::assertSame($before, $article->status());
        self::assertSame([], $article->pullEvents());
    }

    private function inStatus(string $status): Article
    {
        $article = $this->draft();
        if ('in_review' === $status) {
            $article->submitForReview($this->agent, $this->now);
        } elseif ('published' === $status || 'unpublished' === $status) {
            $article->publish($this->owner, false, null, $this->now);
        }
        if ('unpublished' === $status) {
            $article->unpublish($this->owner, $this->now);
        }
        $article->pullEvents();

        return $article;
    }

    public function testDeletePublishedArticleIsRefused(): void
    {
        $article = $this->published();

        try {
            $article->markDeleted($this->owner, $this->now);
            self::fail('InvalidArticle attendue.');
        } catch (InvalidArticle $e) {
            self::assertSame([['field' => 'status', 'message' => "Dépubliez l'article avant de le supprimer."]], $e->violations);
        }
        self::assertSame([], $article->pullEvents());
    }

    public function testAgentCannotDelete(): void
    {
        $article = $this->draft();

        $this->expectException(Forbidden::class);
        $article->markDeleted($this->agent, $this->now);
    }

    public function testOwnerDeletesDraftAndUnpublished(): void
    {
        $draft = $this->draft();
        $draft->markDeleted($this->owner, $this->now);
        self::assertSame('article.deleted', $this->only($draft)->auditAction());

        $article = $this->published();
        $article->unpublish($this->owner, $this->now);
        $article->pullEvents();
        $article->markDeleted($this->owner, $this->now);
        self::assertSame('article.deleted', $this->only($article)->auditAction());
    }

    public function testEveryTransitionRecordsAnAuditableEventWithActor(): void
    {
        $at = $this->now->modify('+5 minutes');
        $article = Article::create('art-1', $this->complete(), $this->agent, $this->now);
        $article->submitForReview($this->agent, $this->now);
        $article->backToDraft($this->owner, $this->now);
        $article->publish($this->owner, false, $at, $this->now);
        $article->unpublish($this->owner, $this->now);
        $article->markDeleted($this->owner, $at);

        $events = $article->pullEvents();

        self::assertSame([], $article->pullEvents());
        self::assertSame(
            [
                'article.created',
                'article.submitted_for_review',
                'article.sent_back_to_draft',
                'article.published',
                'article.unpublished',
                'article.deleted',
            ],
            array_map(static fn(\App\Shared\Domain\DomainEvent $e): string => $e instanceof AuditableEvent ? $e->auditAction() : '', $events),
        );
        $actors = [];
        foreach ($events as $event) {
            self::assertInstanceOf(ArticleEvent::class, $event);
            self::assertSame('article', $event->auditSubjectType());
            self::assertSame('art-1', $event->auditSubjectId());
            self::assertSame(['slug' => 'mon-titre', 'title' => 'Mon titre'], array_diff_key($event->auditPayload(), ['publishedAt' => 1]));
            $actors[] = $event->actor()->accountId;
        }
        self::assertSame(['agent-1', 'agent-1', 'owner-1', 'owner-1', 'owner-1', 'owner-1'], $actors);
        self::assertEquals($this->now, $events[0]->occurredAt());
        self::assertEquals($at, $events[5]->occurredAt());
        self::assertInstanceOf(ArticleEvent::class, $events[3]);
        self::assertInstanceOf(ArticleEvent::class, $events[0]);
        self::assertSame($at->format(\DATE_ATOM), $events[3]->auditPayload()['publishedAt']);
        self::assertArrayNotHasKey('publishedAt', $events[0]->auditPayload());
    }

    public function testIllegalTransitionsAreRefused(): void
    {
        $this->assertRefused(fn(Article $a) => $a->publish($this->owner, false, null, $this->now), $this->published());
        $this->assertRefused(fn(Article $a) => $a->backToDraft($this->owner, $this->now), $this->published());
        $this->assertRefused(fn(Article $a) => $a->submitForReview($this->agent, $this->now), $this->published());
        $this->assertRefused(fn(Article $a) => $a->backToDraft($this->owner, $this->now), $this->draft());

        $inReview = $this->draft();
        $inReview->submitForReview($this->agent, $this->now);
        $this->assertRefused(fn(Article $a) => $a->submitForReview($this->agent, $this->now), $inReview);

        $this->assertRefused(fn(Article $a) => $a->unpublish($this->owner, $this->now), $this->draft());
    }

    public function testCreatedAtIsFixedAndUpdatedAtFollowsEveryChange(): void
    {
        $article = Article::create('art-1', $this->complete(), $this->agent, $this->now);
        self::assertSame($this->now, $article->createdAt());
        self::assertSame($this->now, $article->updatedAt());

        $steps = [
            fn(\DateTimeImmutable $at) => $article->submitForReview($this->agent, $at),
            fn(\DateTimeImmutable $at) => $article->backToDraft($this->owner, $at),
            fn(\DateTimeImmutable $at): \App\Shared\Domain\Revision\EditOutcome => $article->edit(['body' => 'Autre corps'], $article->version(), $this->agent, false, $at),
            fn(\DateTimeImmutable $at) => $article->publish($this->owner, false, null, $at),
            fn(\DateTimeImmutable $at): \App\Shared\Domain\Revision\EditOutcome => $article->edit(['title' => 'Révision'], $article->version(), $this->agent, false, $at),
            fn(\DateTimeImmutable $at) => $article->rejectRevision($article->version(), $this->owner, $at),
            fn(\DateTimeImmutable $at): \App\Shared\Domain\Revision\EditOutcome => $article->edit(['title' => 'Révision'], $article->version(), $this->agent, false, $at),
            fn(\DateTimeImmutable $at): \App\Shared\Domain\Revision\EditOutcome => $article->edit(['title' => 'Mon titre'], $article->version(), $this->agent, false, $at),
            fn(\DateTimeImmutable $at): \App\Shared\Domain\Revision\EditOutcome => $article->edit(['title' => 'Révision'], $article->version(), $this->agent, false, $at),
            fn(\DateTimeImmutable $at) => $article->approveRevision($article->version(), $this->owner, $at),
            fn(\DateTimeImmutable $at) => $article->unpublish($this->owner, $at),
        ];
        foreach ($steps as $minutes => $step) {
            $at = $this->now->modify(\sprintf('+%d minutes', $minutes + 1));
            $step($at);
            self::assertSame($at, $article->updatedAt(), \sprintf('Étape %d', $minutes));
        }
        self::assertSame($this->now, $article->createdAt());
    }

    public function testMalformedSlugDoesNotHideOtherViolations(): void
    {
        $article = $this->published();

        try {
            $article->edit(['slug' => 'Pas Bon', 'title' => str_repeat('t', 121), 'description' => ''], $article->version(), $this->owner, false, $this->now);
            self::fail('InvalidArticle attendue.');
        } catch (InvalidArticle $e) {
            self::assertSame([
                ['field' => 'slug', 'message' => 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.'],
                ['field' => 'title', 'message' => '120 caractères maximum.'],
                ['field' => 'description', 'message' => 'La description est obligatoire pour publier.'],
            ], $e->violations);
        }
        self::assertSame('Mon titre', $article->content()->title);
        self::assertSame([], $article->pullEvents());
    }

    public function testMalformedSlugAloneIsReported(): void
    {
        $article = $this->draft();

        try {
            $article->edit(['slug' => '-'], $article->version(), $this->owner, false, $this->now);
            self::fail('InvalidArticle attendue.');
        } catch (InvalidArticle $e) {
            self::assertSame([['field' => 'slug', 'message' => 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.']], $e->violations);
        }
    }

    public function testNoChangeAndDeletionLeaveUpdatedAt(): void
    {
        $article = $this->draft();
        $later = $this->now->modify('+1 hour');

        $article->edit(['title' => 'Mon titre'], $article->version(), $this->agent, false, $later);
        $article->markDeleted($this->owner, $later);

        self::assertSame($this->now, $article->updatedAt());
    }

    public function testStatusLabels(): void
    {
        self::assertSame('Brouillon', PublicationStatus::Draft->label());
        self::assertSame('En relecture', PublicationStatus::InReview->label());
        self::assertSame('Publié', PublicationStatus::Published->label());
        self::assertSame('Programmé', PublicationStatus::Published->label(true));
        self::assertSame('Dépublié', PublicationStatus::Unpublished->label());
        self::assertSame('Brouillon', PublicationStatus::Draft->label(true));
    }

    private function only(Article $article): AuditableEvent
    {
        $events = $article->pullEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(AuditableEvent::class, $events[0]);

        return $events[0];
    }

    private function assertRefused(callable $action, Article $article): void
    {
        $article->pullEvents();
        $status = $article->status();
        try {
            $action($article);
            self::fail('Transition illégale acceptée.');
        } catch (InvalidArticle $e) {
            self::assertSame('status', $e->violations[0]['field']);
        }
        self::assertSame($status, $article->status());
        self::assertSame([], $article->pullEvents());
    }
}
