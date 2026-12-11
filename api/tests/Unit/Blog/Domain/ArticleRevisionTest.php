<?php

declare(strict_types=1);

namespace App\Tests\Unit\Blog\Domain;

use App\Blog\Domain\Article;
use App\Blog\Domain\ArticleContent;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Shared\Domain\Revision\EditOutcome;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Revision\PendingRevision;
use App\Shared\Domain\Slug;
use App\Shared\Domain\Revision\StaleVersion;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\AuditableEvent;
use App\Shared\Domain\Forbidden;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Règle la plus sensible du projet : une modification de l'agent ne change
 * jamais la version en ligne d'un article publié avant validation par Jean.
 */
final class ArticleRevisionTest extends TestCase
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

    private function draft(): Article
    {
        $article = Article::create('art-1', $this->complete(), $this->agent, $this->now);
        $article->pullEvents();

        return $article;
    }

    private function published(?\DateTimeImmutable $publishedAt = null): Article
    {
        $article = $this->draft();
        $article->publish($this->owner, false, $publishedAt, $this->now);
        $article->pullEvents();

        return $article;
    }

    private function withRevision(): Article
    {
        $article = $this->published();
        $article->edit(['title' => 'Titre révisé', 'slug' => 'titre-revise'], 1, $this->agent, false, $this->now);
        $article->pullEvents();

        return $article;
    }

    private function inStatus(string $status): Article
    {
        $article = $this->draft();
        if ('in_review' === $status) {
            $article->submitForReview($this->agent, $this->now);
        } elseif ('unpublished' === $status) {
            $article->publish($this->owner, false, null, $this->now);
            $article->unpublish($this->owner, $this->now);
        }
        $article->pullEvents();

        return $article;
    }

    /**
     * @return PendingRevision<ArticleContent>
     */
    private function revision(Article $article): PendingRevision
    {
        $revision = $article->pendingRevision();
        self::assertInstanceOf(PendingRevision::class, $revision);

        return $revision;
    }

    private function only(Article $article): AuditableEvent
    {
        $events = $article->pullEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(AuditableEvent::class, $events[0]);

        return $events[0];
    }

    public function testAgentEditOfPublishedArticleLeavesLiveContentUntouched(): void
    {
        $article = $this->published();
        $live = $article->content();
        $at = $this->now->modify('+1 hour');

        $outcome = $article->edit([
            'title' => 'Nouveau titre',
            'slug' => 'nouveau-titre',
            'coverMediaId' => 'media-1',
            'coverAlt' => 'Une image',
            'body' => 'Un autre corps',
        ], 1, $this->agent, false, $at);

        self::assertSame(EditOutcome::RevisionSaved, $outcome);
        self::assertSame($live, $article->content());
        self::assertTrue($this->complete()->equals($article->content()));
        self::assertSame([], $article->formerSlugs());
        self::assertSame(PublicationStatus::Published, $article->status());
        self::assertTrue($article->isVisibleAt($at));

        $revision = $this->revision($article);
        self::assertSame('Nouveau titre', $revision->content->title);
        self::assertSame('nouveau-titre', $revision->content->slug->value);
        self::assertSame('media-1', $revision->content->coverMediaId);
        self::assertSame('Une image', $revision->content->coverAlt);
        self::assertSame('Un autre corps', $revision->content->body);
        self::assertSame('Une description', $revision->content->description);
        self::assertSame('agent-1', $revision->authorId);
        self::assertSame(ActorRole::Agent, $revision->authorRole);
        self::assertEquals($at, $revision->createdAt);

        $event = $this->only($article);
        self::assertSame('article.revision_saved', $event->auditAction());
        self::assertSame('article', $event->auditSubjectType());
        self::assertSame('art-1', $event->auditSubjectId());
        self::assertSame('agent-1', $event->actor()->accountId);
        self::assertEquals($at, $event->occurredAt());
        self::assertSame(
            ['fields' => ['body', 'coverAlt', 'coverMediaId', 'slug', 'title'], 'authorRole' => 'agent'],
            $event->auditPayload(),
        );
    }

    public function testAgentEditStaysARevisionEvenWhenAgentCanPublish(): void
    {
        $article = $this->draft();
        $article->publish($this->agent, true, null, $this->now);
        $live = $article->content();

        $outcome = $article->edit(['title' => 'Nouveau titre'], 1, $this->agent, false, $this->now);

        self::assertSame(EditOutcome::RevisionSaved, $outcome);
        self::assertSame($live, $article->content());
        self::assertSame('Nouveau titre', $this->revision($article)->content->title);
    }

    public function testScheduledArticleIsStillEditedAsRevisionByAgent(): void
    {
        $article = $this->published($this->now->modify('+1 week'));
        $live = $article->content();

        self::assertSame(EditOutcome::RevisionSaved, $article->edit(['title' => 'Autre'], 1, $this->agent, false, $this->now));
        self::assertSame($live, $article->content());
    }

    public function testSecondAgentEditReplacesThePendingRevision(): void
    {
        $article = $this->published();
        $live = $article->content();
        $later = $this->now->modify('+2 hours');
        $article->edit(['title' => 'Premier titre'], 1, $this->owner, true, $this->now);
        $article->pullEvents();

        $outcome = $article->edit(['body' => 'Corps révisé'], 1, $this->agent, false, $later);

        self::assertSame(EditOutcome::RevisionSaved, $outcome);
        self::assertSame($live, $article->content());
        $revision = $this->revision($article);
        self::assertSame('Premier titre', $revision->content->title);
        self::assertSame('Corps révisé', $revision->content->body);
        self::assertSame('agent-1', $revision->authorId);
        self::assertSame(ActorRole::Agent, $revision->authorRole);
        self::assertEquals($later, $revision->createdAt);
        self::assertSame(['fields' => ['body', 'title'], 'authorRole' => 'agent'], $this->only($article)->auditPayload());
    }

    public function testOwnerEditOfPublishedArticleAppliesDirectly(): void
    {
        $article = $this->published();
        $at = $this->now->modify('+1 hour');

        $outcome = $article->edit(['title' => 'Titre corrigé', 'description' => 'Autre description'], 1, $this->owner, false, $at);

        self::assertSame(EditOutcome::Applied, $outcome);
        self::assertSame('Titre corrigé', $article->content()->title);
        self::assertSame('Autre description', $article->content()->description);
        self::assertNull($article->pendingRevision());
        self::assertSame([], $article->formerSlugs());

        $event = $this->only($article);
        self::assertSame('article.edited', $event->auditAction());
        self::assertSame('owner-1', $event->actor()->accountId);
        self::assertEquals($at, $event->occurredAt());
        self::assertSame(['fields' => ['description', 'title'], 'slug' => 'mon-titre'], $event->auditPayload());
    }

    public function testOwnerCanChooseRevision(): void
    {
        $article = $this->published();
        $live = $article->content();

        $outcome = $article->edit(['title' => 'Proposition'], 1, $this->owner, true, $this->now);

        self::assertSame(EditOutcome::RevisionSaved, $outcome);
        self::assertSame($live, $article->content());
        $revision = $this->revision($article);
        self::assertSame('owner-1', $revision->authorId);
        self::assertSame(ActorRole::Owner, $revision->authorRole);
        self::assertSame(['fields' => ['title'], 'authorRole' => 'owner'], $this->only($article)->auditPayload());
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function directEdits(): iterable
    {
        foreach (['draft', 'in_review', 'unpublished'] as $status) {
            yield $status . ' / agent' => [$status, 'agent', false];
            yield $status . ' / owner' => [$status, 'owner', false];
            yield $status . ' / owner asRevision' => [$status, 'owner', true];
            yield $status . ' / agent asRevision' => [$status, 'agent', true];
        }
    }

    #[DataProvider('directEdits')]
    public function testArticleNotOnlineIsEditedDirectly(string $status, string $who, bool $asRevision): void
    {
        $article = $this->inStatus($status);
        $actor = 'owner' === $who ? $this->owner : $this->agent;

        $outcome = $article->edit(['title' => 'Modifié'], 1, $actor, $asRevision, $this->now);

        self::assertSame(EditOutcome::Applied, $outcome);
        self::assertSame('Modifié', $article->content()->title);
        self::assertNull($article->pendingRevision());
        self::assertSame('article.edited', $this->only($article)->auditAction());
    }

    public function testDraftMayBecomeIncompleteButNeverInvalid(): void
    {
        $article = $this->draft();

        self::assertSame(EditOutcome::Applied, $article->edit(['description' => '', 'categoryId' => null], 1, $this->agent, false, $this->now));
        self::assertSame('', $article->content()->description);

        $article->pullEvents();
        $before = $article->content();
        try {
            $article->edit(['title' => ' '], 1, $this->agent, false, $this->now);
            self::fail('InvalidArticle attendue.');
        } catch (InvalidArticle $e) {
            self::assertSame([['field' => 'title', 'message' => 'Le titre est obligatoire.']], $e->violations);
        }
        self::assertSame($before, $article->content());
        self::assertSame([], $article->pullEvents());
    }

    public function testEditThatWouldMakePublishedArticleIncompleteIsRefused(): void
    {
        foreach ([[$this->agent, false], [$this->owner, false], [$this->owner, true]] as [$actor, $asRevision]) {
            $article = $this->published();
            $live = $article->content();

            try {
                $article->edit(['description' => '', 'coverMediaId' => 'media-1'], 1, $actor, $asRevision, $this->now);
                self::fail('InvalidArticle attendue.');
            } catch (InvalidArticle $e) {
                self::assertSame(['description', 'coverAlt'], array_column($e->violations, 'field'));
            }
            self::assertSame($live, $article->content());
            self::assertNull($article->pendingRevision());
            self::assertSame([], $article->pullEvents());
        }
    }

    public function testRevisionOnTopOfPendingRevisionMustStayComplete(): void
    {
        $article = $this->withRevision();
        $revision = $article->pendingRevision();

        try {
            $article->edit(['body' => ''], 1, $this->agent, false, $this->now);
            self::fail('InvalidArticle attendue.');
        } catch (InvalidArticle $e) {
            self::assertSame('body', $e->violations[0]['field']);
        }
        self::assertSame($revision, $article->pendingRevision());
    }

    public function testStaleVersionIsRefused(): void
    {
        foreach ([0, 2] as $stale) {
            $article = $this->published();
            $live = $article->content();

            try {
                $article->edit(['title' => 'Autre'], $stale, $this->agent, false, $this->now);
                self::fail('StaleVersion attendue.');
            } catch (StaleVersion $e) {
                self::assertSame('Le contenu a été modifié entre-temps. Rechargez la page.', $e->getMessage());
            }
            self::assertSame($live, $article->content());
            self::assertNull($article->pendingRevision());
            self::assertSame(1, $article->version());
            self::assertSame([], $article->pullEvents());
        }
    }

    public function testStaleVersionIsCheckedBeforeAnythingElse(): void
    {
        $article = $this->published();

        foreach ([['title' => ''], ['slug' => 'Pas Un Slug'], ['unknown' => 'x'], ['description' => '']] as $changes) {
            try {
                $article->edit($changes, 2, $this->agent, false, $this->now);
                self::fail('StaleVersion attendue.');
            } catch (StaleVersion) {
            }
        }
        self::assertNull($article->pendingRevision());
        self::assertSame([], $article->pullEvents());
    }

    public function testApproveSwapsContentAndKeepsFormerSlug(): void
    {
        $article = $this->withRevision();
        $revised = $this->revision($article)->content;
        $at = $this->now->modify('+1 day');

        $article->approveRevision(1, $this->owner, $at);

        self::assertSame($revised, $article->content());
        self::assertSame('titre-revise', $article->content()->slug->value);
        self::assertNull($article->pendingRevision());
        self::assertSame(['mon-titre'], $article->formerSlugs());
        self::assertSame(PublicationStatus::Published, $article->status());

        $event = $this->only($article);
        self::assertSame('article.revision_approved', $event->auditAction());
        self::assertSame('owner-1', $event->actor()->accountId);
        self::assertEquals($at, $event->occurredAt());
        self::assertSame(['fields' => ['slug', 'title']], $event->auditPayload());
    }

    public function testApproveWithoutSlugChangeKeepsNoFormerSlug(): void
    {
        $article = $this->published();
        $article->edit(['title' => 'Autre'], 1, $this->agent, false, $this->now);

        $article->approveRevision(1, $this->owner, $this->now);

        self::assertSame('Autre', $article->content()->title);
        self::assertSame([], $article->formerSlugs());
    }

    public function testRejectDropsRevision(): void
    {
        $article = $this->withRevision();
        $live = $article->content();
        $at = $this->now->modify('+1 day');

        $article->rejectRevision(1, $this->owner, $at);

        self::assertNull($article->pendingRevision());
        self::assertSame($live, $article->content());
        self::assertSame([], $article->formerSlugs());

        $event = $this->only($article);
        self::assertSame('article.revision_rejected', $event->auditAction());
        self::assertSame('owner-1', $event->actor()->accountId);
        self::assertEquals($at, $event->occurredAt());
        self::assertSame(['fields' => ['slug', 'title']], $event->auditPayload());
    }

    public function testAgentCannotApproveOrReject(): void
    {
        $article = $this->withRevision();
        $live = $article->content();
        $revision = $article->pendingRevision();

        foreach ([fn() => $article->approveRevision(1, $this->agent, $this->now), fn() => $article->rejectRevision(1, $this->agent, $this->now)] as $call) {
            try {
                $call();
                self::fail('Forbidden attendue.');
            } catch (Forbidden $e) {
                self::assertSame('Action réservée au compte de Jean.', $e->getMessage());
            }
        }
        self::assertSame($live, $article->content());
        self::assertSame($revision, $article->pendingRevision());
        self::assertSame([], $article->pullEvents());
    }

    public function testApproveOrRejectWithoutRevisionFails(): void
    {
        $article = $this->published();

        foreach ([fn() => $article->approveRevision(1, $this->owner, $this->now), fn() => $article->rejectRevision(1, $this->owner, $this->now)] as $call) {
            try {
                $call();
                self::fail('InvalidArticle attendue.');
            } catch (InvalidArticle $e) {
                self::assertSame([['field' => 'revision', 'message' => 'Aucune révision en attente.']], $e->violations);
            }
        }
        self::assertSame([], $article->pullEvents());
    }

    public function testUnpublishKeepsPendingRevision(): void
    {
        $article = $this->withRevision();
        $revision = $article->pendingRevision();

        $article->unpublish($this->owner, $this->now);
        self::assertSame($revision, $article->pendingRevision());

        $article->publish($this->owner, false, null, $this->now);
        self::assertSame($revision, $article->pendingRevision());

        $article->unpublish($this->owner, $this->now);
        $article->markDeleted($this->owner, $this->now);
        self::assertSame($revision, $article->pendingRevision());
    }

    public function testApproveOnUnpublishedArticleKeepsFormerSlug(): void
    {
        $article = $this->withRevision();
        $article->unpublish($this->owner, $this->now);

        $article->approveRevision(1, $this->owner, $this->now);

        self::assertSame('titre-revise', $article->content()->slug->value);
        self::assertSame(['mon-titre'], $article->formerSlugs());
    }

    public function testNoOpEditCreatesNothing(): void
    {
        $published = $this->published();
        $live = $published->content();
        self::assertSame(EditOutcome::Unchanged, $published->edit(['title' => 'Mon titre'], 1, $this->agent, false, $this->now));
        self::assertSame(EditOutcome::Unchanged, $published->edit([], 1, $this->owner, false, $this->now));
        self::assertSame($live, $published->content());
        self::assertNull($published->pendingRevision());
        self::assertSame([], $published->pullEvents());

        $draft = $this->draft();
        $content = $draft->content();
        self::assertSame(EditOutcome::Unchanged, $draft->edit(['slug' => 'mon-titre', 'body' => ' Un corps '], 1, $this->agent, false, $this->now));
        self::assertSame($content, $draft->content());
        self::assertSame([], $draft->pullEvents());
    }

    public function testNoOpIsComparedToThePendingRevision(): void
    {
        $article = $this->withRevision();
        $revision = $article->pendingRevision();

        $outcome = $article->edit(['title' => 'Titre révisé'], 1, $this->agent, false, $this->now->modify('+1 hour'));

        self::assertSame(EditOutcome::Unchanged, $outcome);
        self::assertSame($revision, $article->pendingRevision());
        self::assertSame([], $article->pullEvents());

    }

    public function testRevisionBackToLiveContentWithdrawsThePendingRevision(): void
    {
        $article = $this->withRevision();
        $live = $article->content();

        $outcome = $article->edit(['title' => 'Mon titre', 'slug' => 'mon-titre'], 1, $this->agent, false, $this->now);

        self::assertSame(EditOutcome::Unchanged, $outcome);
        self::assertNull($article->pendingRevision());
        self::assertSame($live, $article->content());
        $event = $this->only($article);
        self::assertSame('article.revision_withdrawn', $event->auditAction());
        self::assertSame('agent-1', $event->actor()->accountId);
        self::assertSame(['authorRole' => 'agent'], $event->auditPayload());

        self::assertSame(EditOutcome::Unchanged, $article->edit(['title' => 'Mon titre'], 1, $this->owner, true, $this->now));
        self::assertSame([], $article->pullEvents());
    }

    public function testOwnerDirectEditIsCarriedIntoPendingRevision(): void
    {
        $article = $this->published();
        $at = $this->now->modify('+1 hour');
        $article->edit(['body' => "Corps de l'agent"], 1, $this->agent, false, $at);
        $article->pullEvents();

        $outcome = $article->edit(['slug' => 'slug-de-jean', 'title' => 'Titre de Jean'], 1, $this->owner, false, $this->now);

        self::assertSame(EditOutcome::Applied, $outcome);
        self::assertSame('slug-de-jean', $article->content()->slug->value);
        self::assertSame('Un corps', $article->content()->body);
        self::assertSame(['mon-titre'], $article->formerSlugs());
        self::assertSame(['fields' => ['slug', 'title'], 'slug' => 'slug-de-jean'], $this->only($article)->auditPayload());

        $revision = $this->revision($article);
        self::assertSame('slug-de-jean', $revision->content->slug->value);
        self::assertSame('Titre de Jean', $revision->content->title);
        self::assertSame("Corps de l'agent", $revision->content->body);
        self::assertSame('agent-1', $revision->authorId);
        self::assertSame(ActorRole::Agent, $revision->authorRole);
        self::assertEquals($at, $revision->createdAt);

        $article->approveRevision(1, $this->owner, $this->now);

        self::assertSame('slug-de-jean', $article->content()->slug->value);
        self::assertSame('Titre de Jean', $article->content()->title);
        self::assertSame("Corps de l'agent", $article->content()->body);
        self::assertSame(['mon-titre'], $article->formerSlugs());
    }

    public function testOwnerDirectEditKeepsAgentValueOnConflictingField(): void
    {
        $article = $this->withRevision();

        $article->edit(['slug' => 'slug-de-jean', 'description' => 'Description de Jean'], 1, $this->owner, false, $this->now);

        self::assertSame('slug-de-jean', $article->content()->slug->value);
        self::assertSame(['mon-titre'], $article->formerSlugs());
        $revision = $this->revision($article);
        self::assertSame('titre-revise', $revision->content->slug->value);
        self::assertSame('Titre révisé', $revision->content->title);
        self::assertSame('Description de Jean', $revision->content->description);

        $article->approveRevision(1, $this->owner, $this->now);

        self::assertSame('titre-revise', $article->content()->slug->value);
        self::assertSame('Description de Jean', $article->content()->description);
        self::assertSame(['mon-titre', 'slug-de-jean'], $article->formerSlugs());
    }

    public function testOwnerDirectEditMatchingTheRevisionWithdrawsIt(): void
    {
        $article = $this->withRevision();

        $article->edit(['title' => 'Titre révisé', 'slug' => 'titre-revise'], 1, $this->owner, false, $this->now);

        self::assertNull($article->pendingRevision());
        self::assertSame(
            ['article.edited', 'article.revision_withdrawn'],
            array_map(static fn(\App\Shared\Domain\DomainEvent $e): string => $e instanceof AuditableEvent ? $e->auditAction() : '', $article->pullEvents()),
        );
    }

    public function testApproveRevalidatesARevisionMadeIncompleteByRebase(): void
    {
        $article = $this->draft();
        $article->edit(['coverMediaId' => 'media-1', 'coverAlt' => 'Une image'], 1, $this->owner, false, $this->now);
        $article->publish($this->owner, false, null, $this->now);
        $article->edit(['coverMediaId' => 'media-2'], 1, $this->agent, false, $this->now);
        $article->edit(['coverMediaId' => null, 'coverAlt' => null], 1, $this->owner, false, $this->now);
        $article->pullEvents();
        $live = $article->content();
        $revision = $article->pendingRevision();

        try {
            $article->approveRevision(1, $this->owner, $this->now);
            self::fail('InvalidArticle attendue.');
        } catch (InvalidArticle $e) {
            self::assertSame([['field' => 'coverAlt', 'message' => "Décrivez l'image de couverture."]], $e->violations);
        }
        self::assertSame($live, $article->content());
        self::assertSame($revision, $article->pendingRevision());
        self::assertSame([], $article->pullEvents());

        $article->unpublish($this->owner, $this->now);
        $article->approveRevision(1, $this->owner, $this->now);
        self::assertSame('media-2', $article->content()->coverMediaId);
    }

    public function testApproveWithStaleVersionIsRefusedAndChangesNothing(): void
    {
        $article = $this->withRevision();
        $live = $article->content();
        $revision = $article->pendingRevision();

        foreach ([[2, $this->owner], [0, $this->agent]] as [$stale, $actor]) {
            try {
                $article->approveRevision($stale, $actor, $this->now);
                self::fail('StaleVersion attendue.');
            } catch (StaleVersion) {
            }
        }
        self::assertSame($live, $article->content());
        self::assertSame($revision, $article->pendingRevision());
        self::assertSame([], $article->formerSlugs());
        self::assertSame([], $article->pullEvents());

        $this->expectException(StaleVersion::class);
        $this->published()->approveRevision(2, $this->owner, $this->now);
    }

    public function testRejectWithStaleVersionIsRefused(): void
    {
        $article = $this->withRevision();
        $revision = $article->pendingRevision();

        foreach ([[2, $this->owner], [0, $this->agent]] as [$stale, $actor]) {
            try {
                $article->rejectRevision($stale, $actor, $this->now);
                self::fail('StaleVersion attendue.');
            } catch (StaleVersion) {
            }
        }
        self::assertSame($revision, $article->pendingRevision());
        self::assertSame([], $article->pullEvents());

        $this->expectException(StaleVersion::class);
        $this->published()->rejectRevision(2, $this->owner, $this->now);
    }

    public function testAgentAskingForRevisionOnPublishedArticleSavesRevision(): void
    {
        $article = $this->published();
        $live = $article->content();

        self::assertSame(EditOutcome::RevisionSaved, $article->edit(['title' => 'Autre'], 1, $this->agent, true, $this->now));
        self::assertSame($live, $article->content());
    }

    public function testOwnerDirectEditOnScheduledArticleApplies(): void
    {
        $article = $this->published($this->now->modify('+1 week'));

        self::assertSame(EditOutcome::Applied, $article->edit(['title' => 'Autre'], 1, $this->owner, false, $this->now));
        self::assertSame('Autre', $article->content()->title);
        self::assertNull($article->pendingRevision());
    }

    public function testNewSlugEqualToFormerSlugRemovesIt(): void
    {
        $article = $this->published();

        $article->edit(['slug' => 'deuxieme'], 1, $this->owner, false, $this->now);
        $article->edit(['slug' => 'troisieme'], 1, $this->owner, false, $this->now);
        self::assertSame(['mon-titre', 'deuxieme'], $article->formerSlugs());

        $article->edit(['slug' => 'mon-titre'], 1, $this->owner, false, $this->now);
        self::assertSame(['deuxieme', 'troisieme'], $article->formerSlugs());

        $article->edit(['slug' => 'deuxieme'], 1, $this->owner, false, $this->now);
        self::assertSame(['troisieme', 'mon-titre'], $article->formerSlugs());
    }

    public function testUnpublishedSlugChangeIsRecordedButNeverPublishedOneIsNot(): void
    {
        $unpublished = $this->inStatus('unpublished');
        $unpublished->edit(['slug' => 'autre'], 1, $this->agent, false, $this->now);
        self::assertSame(['mon-titre'], $unpublished->formerSlugs());

        foreach (['draft', 'in_review'] as $status) {
            $article = $this->inStatus($status);
            $article->edit(['slug' => 'autre'], 1, $this->agent, false, $this->now);
            self::assertSame('autre', $article->content()->slug->value);
            self::assertSame([], $article->formerSlugs(), $status);
        }
    }
}
