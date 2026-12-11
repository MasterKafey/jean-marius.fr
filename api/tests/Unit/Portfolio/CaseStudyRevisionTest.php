<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portfolio;

use App\Portfolio\Domain\CaseStudy;
use App\Portfolio\Domain\CaseStudyContent;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Shared\Domain\Revision\EditOutcome;
use App\Portfolio\Domain\InvalidCaseStudy;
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
 * jamais la version en ligne d'une étude de cas publiée avant validation par Jean.
 */
final class CaseStudyRevisionTest extends TestCase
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

    private function complete(): CaseStudyContent
    {
        return new CaseStudyContent('Mon titre', Slug::fromString('mon-titre'), description: 'Une description', summary: 'Un résumé', body: 'Un corps');
    }

    private function draft(): CaseStudy
    {
        $caseStudy = CaseStudy::create('cs-1', $this->complete(), $this->agent, $this->now);
        $caseStudy->pullEvents();

        return $caseStudy;
    }

    private function published(?\DateTimeImmutable $publishedAt = null): CaseStudy
    {
        $caseStudy = $this->draft();
        $caseStudy->publish($this->owner, false, $publishedAt, $this->now);
        $caseStudy->pullEvents();

        return $caseStudy;
    }

    private function withRevision(): CaseStudy
    {
        $caseStudy = $this->published();
        $caseStudy->edit(['title' => 'Titre révisé', 'slug' => 'titre-revise'], 1, $this->agent, false, $this->now);
        $caseStudy->pullEvents();

        return $caseStudy;
    }

    private function inStatus(string $status): CaseStudy
    {
        $caseStudy = $this->draft();
        if ('in_review' === $status) {
            $caseStudy->submitForReview($this->agent, $this->now);
        } elseif ('unpublished' === $status) {
            $caseStudy->publish($this->owner, false, null, $this->now);
            $caseStudy->unpublish($this->owner, $this->now);
        }
        $caseStudy->pullEvents();

        return $caseStudy;
    }

    /**
     * @return PendingRevision<CaseStudyContent>
     */
    private function revision(CaseStudy $caseStudy): PendingRevision
    {
        $revision = $caseStudy->pendingRevision();
        self::assertInstanceOf(PendingRevision::class, $revision);

        return $revision;
    }

    private function only(CaseStudy $caseStudy): AuditableEvent
    {
        $events = $caseStudy->pullEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(AuditableEvent::class, $events[0]);

        return $events[0];
    }

    public function testAgentEditOfPublishedCaseStudyLeavesLiveContentUntouched(): void
    {
        $caseStudy = $this->published();
        $live = $caseStudy->content();
        $at = $this->now->modify('+1 hour');

        $outcome = $caseStudy->edit([
            'title' => 'Nouveau titre',
            'slug' => 'nouveau-titre',
            'coverMediaId' => 'media-1',
            'coverAlt' => 'Une image',
            'body' => 'Un autre corps',
        ], 1, $this->agent, false, $at);

        self::assertSame(EditOutcome::RevisionSaved, $outcome);
        self::assertSame($live, $caseStudy->content());
        self::assertTrue($this->complete()->equals($caseStudy->content()));
        self::assertSame([], $caseStudy->formerSlugs());
        self::assertSame(PublicationStatus::Published, $caseStudy->status());
        self::assertTrue($caseStudy->isVisibleAt($at));

        $revision = $this->revision($caseStudy);
        self::assertSame('Nouveau titre', $revision->content->title);
        self::assertSame('nouveau-titre', $revision->content->slug->value);
        self::assertSame('media-1', $revision->content->coverMediaId);
        self::assertSame('Une image', $revision->content->coverAlt);
        self::assertSame('Un autre corps', $revision->content->body);
        self::assertSame('Une description', $revision->content->description);
        self::assertSame('agent-1', $revision->authorId);
        self::assertSame(ActorRole::Agent, $revision->authorRole);
        self::assertEquals($at, $revision->createdAt);

        $event = $this->only($caseStudy);
        self::assertSame('case_study.revision_saved', $event->auditAction());
        self::assertSame('case_study', $event->auditSubjectType());
        self::assertSame('cs-1', $event->auditSubjectId());
        self::assertSame('agent-1', $event->actor()->accountId);
        self::assertEquals($at, $event->occurredAt());
        self::assertSame(
            ['fields' => ['body', 'coverAlt', 'coverMediaId', 'slug', 'title'], 'authorRole' => 'agent'],
            $event->auditPayload(),
        );
    }

    public function testAgentEditStaysARevisionEvenWhenAgentCanPublish(): void
    {
        $caseStudy = $this->draft();
        $caseStudy->publish($this->agent, true, null, $this->now);
        $live = $caseStudy->content();

        $outcome = $caseStudy->edit(['title' => 'Nouveau titre'], 1, $this->agent, false, $this->now);

        self::assertSame(EditOutcome::RevisionSaved, $outcome);
        self::assertSame($live, $caseStudy->content());
        self::assertSame('Nouveau titre', $this->revision($caseStudy)->content->title);
    }

    public function testScheduledCaseStudyIsStillEditedAsRevisionByAgent(): void
    {
        $caseStudy = $this->published($this->now->modify('+1 week'));
        $live = $caseStudy->content();

        self::assertSame(EditOutcome::RevisionSaved, $caseStudy->edit(['title' => 'Autre'], 1, $this->agent, false, $this->now));
        self::assertSame($live, $caseStudy->content());
    }

    public function testSecondAgentEditReplacesThePendingRevision(): void
    {
        $caseStudy = $this->published();
        $live = $caseStudy->content();
        $later = $this->now->modify('+2 hours');
        $caseStudy->edit(['title' => 'Premier titre'], 1, $this->owner, true, $this->now);
        $caseStudy->pullEvents();

        $outcome = $caseStudy->edit(['body' => 'Corps révisé'], 1, $this->agent, false, $later);

        self::assertSame(EditOutcome::RevisionSaved, $outcome);
        self::assertSame($live, $caseStudy->content());
        $revision = $this->revision($caseStudy);
        self::assertSame('Premier titre', $revision->content->title);
        self::assertSame('Corps révisé', $revision->content->body);
        self::assertSame('agent-1', $revision->authorId);
        self::assertSame(ActorRole::Agent, $revision->authorRole);
        self::assertEquals($later, $revision->createdAt);
        self::assertSame(['fields' => ['body', 'title'], 'authorRole' => 'agent'], $this->only($caseStudy)->auditPayload());
    }

    public function testOwnerEditOfPublishedCaseStudyAppliesDirectly(): void
    {
        $caseStudy = $this->published();
        $at = $this->now->modify('+1 hour');

        $outcome = $caseStudy->edit(['title' => 'Titre corrigé', 'description' => 'Autre description'], 1, $this->owner, false, $at);

        self::assertSame(EditOutcome::Applied, $outcome);
        self::assertSame('Titre corrigé', $caseStudy->content()->title);
        self::assertSame('Autre description', $caseStudy->content()->description);
        self::assertNull($caseStudy->pendingRevision());
        self::assertSame([], $caseStudy->formerSlugs());

        $event = $this->only($caseStudy);
        self::assertSame('case_study.edited', $event->auditAction());
        self::assertSame('owner-1', $event->actor()->accountId);
        self::assertEquals($at, $event->occurredAt());
        self::assertSame(['fields' => ['description', 'title'], 'slug' => 'mon-titre'], $event->auditPayload());
    }

    public function testOwnerCanChooseRevision(): void
    {
        $caseStudy = $this->published();
        $live = $caseStudy->content();

        $outcome = $caseStudy->edit(['title' => 'Proposition'], 1, $this->owner, true, $this->now);

        self::assertSame(EditOutcome::RevisionSaved, $outcome);
        self::assertSame($live, $caseStudy->content());
        $revision = $this->revision($caseStudy);
        self::assertSame('owner-1', $revision->authorId);
        self::assertSame(ActorRole::Owner, $revision->authorRole);
        self::assertSame(['fields' => ['title'], 'authorRole' => 'owner'], $this->only($caseStudy)->auditPayload());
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
    public function testCaseStudyNotOnlineIsEditedDirectly(string $status, string $who, bool $asRevision): void
    {
        $caseStudy = $this->inStatus($status);
        $actor = 'owner' === $who ? $this->owner : $this->agent;

        $outcome = $caseStudy->edit(['title' => 'Modifié'], 1, $actor, $asRevision, $this->now);

        self::assertSame(EditOutcome::Applied, $outcome);
        self::assertSame('Modifié', $caseStudy->content()->title);
        self::assertNull($caseStudy->pendingRevision());
        self::assertSame('case_study.edited', $this->only($caseStudy)->auditAction());
    }

    public function testDraftMayBecomeIncompleteButNeverInvalid(): void
    {
        $caseStudy = $this->draft();

        self::assertSame(EditOutcome::Applied, $caseStudy->edit(['description' => '', 'summary' => ''], 1, $this->agent, false, $this->now));
        self::assertSame('', $caseStudy->content()->description);

        $caseStudy->pullEvents();
        $before = $caseStudy->content();
        try {
            $caseStudy->edit(['title' => ' '], 1, $this->agent, false, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame([['field' => 'title', 'message' => 'Le titre est obligatoire.']], $e->violations);
        }
        self::assertSame($before, $caseStudy->content());
        self::assertSame([], $caseStudy->pullEvents());
    }

    public function testEditThatWouldMakePublishedCaseStudyIncompleteIsRefused(): void
    {
        foreach ([[$this->agent, false], [$this->owner, false], [$this->owner, true]] as [$actor, $asRevision]) {
            $caseStudy = $this->published();
            $live = $caseStudy->content();

            try {
                $caseStudy->edit(['description' => '', 'coverMediaId' => 'media-1'], 1, $actor, $asRevision, $this->now);
                self::fail('InvalidCaseStudy attendue.');
            } catch (InvalidCaseStudy $e) {
                self::assertSame(['description', 'coverAlt'], array_column($e->violations, 'field'));
            }
            self::assertSame($live, $caseStudy->content());
            self::assertNull($caseStudy->pendingRevision());
            self::assertSame([], $caseStudy->pullEvents());
        }
    }

    public function testRevisionOnTopOfPendingRevisionMustStayComplete(): void
    {
        $caseStudy = $this->withRevision();
        $revision = $caseStudy->pendingRevision();

        try {
            $caseStudy->edit(['body' => ''], 1, $this->agent, false, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame('body', $e->violations[0]['field']);
        }
        self::assertSame($revision, $caseStudy->pendingRevision());
    }

    public function testStaleVersionIsRefused(): void
    {
        foreach ([0, 2] as $stale) {
            $caseStudy = $this->published();
            $live = $caseStudy->content();

            try {
                $caseStudy->edit(['title' => 'Autre'], $stale, $this->agent, false, $this->now);
                self::fail('StaleVersion attendue.');
            } catch (StaleVersion $e) {
                self::assertSame('Le contenu a été modifié entre-temps. Rechargez la page.', $e->getMessage());
            }
            self::assertSame($live, $caseStudy->content());
            self::assertNull($caseStudy->pendingRevision());
            self::assertSame(1, $caseStudy->version());
            self::assertSame([], $caseStudy->pullEvents());
        }
    }

    public function testStaleVersionIsCheckedBeforeAnythingElse(): void
    {
        $caseStudy = $this->published();

        foreach ([['title' => ''], ['slug' => 'Pas Un Slug'], ['unknown' => 'x'], ['description' => '']] as $changes) {
            try {
                $caseStudy->edit($changes, 2, $this->agent, false, $this->now);
                self::fail('StaleVersion attendue.');
            } catch (StaleVersion) {
            }
        }
        self::assertNull($caseStudy->pendingRevision());
        self::assertSame([], $caseStudy->pullEvents());
    }

    public function testApproveSwapsContentAndKeepsFormerSlug(): void
    {
        $caseStudy = $this->withRevision();
        $revised = $this->revision($caseStudy)->content;
        $at = $this->now->modify('+1 day');

        $caseStudy->approveRevision(1, $this->owner, $at);

        self::assertSame($revised, $caseStudy->content());
        self::assertSame('titre-revise', $caseStudy->content()->slug->value);
        self::assertNull($caseStudy->pendingRevision());
        self::assertSame(['mon-titre'], $caseStudy->formerSlugs());
        self::assertSame(PublicationStatus::Published, $caseStudy->status());

        $event = $this->only($caseStudy);
        self::assertSame('case_study.revision_approved', $event->auditAction());
        self::assertSame('owner-1', $event->actor()->accountId);
        self::assertEquals($at, $event->occurredAt());
        self::assertSame(['fields' => ['slug', 'title']], $event->auditPayload());
    }

    public function testApproveWithoutSlugChangeKeepsNoFormerSlug(): void
    {
        $caseStudy = $this->published();
        $caseStudy->edit(['title' => 'Autre'], 1, $this->agent, false, $this->now);

        $caseStudy->approveRevision(1, $this->owner, $this->now);

        self::assertSame('Autre', $caseStudy->content()->title);
        self::assertSame([], $caseStudy->formerSlugs());
    }

    public function testRejectDropsRevision(): void
    {
        $caseStudy = $this->withRevision();
        $live = $caseStudy->content();
        $at = $this->now->modify('+1 day');

        $caseStudy->rejectRevision(1, $this->owner, $at);

        self::assertNull($caseStudy->pendingRevision());
        self::assertSame($live, $caseStudy->content());
        self::assertSame([], $caseStudy->formerSlugs());

        $event = $this->only($caseStudy);
        self::assertSame('case_study.revision_rejected', $event->auditAction());
        self::assertSame('owner-1', $event->actor()->accountId);
        self::assertEquals($at, $event->occurredAt());
        self::assertSame(['fields' => ['slug', 'title']], $event->auditPayload());
    }

    public function testAgentCannotApproveOrReject(): void
    {
        $caseStudy = $this->withRevision();
        $live = $caseStudy->content();
        $revision = $caseStudy->pendingRevision();

        foreach ([fn() => $caseStudy->approveRevision(1, $this->agent, $this->now), fn() => $caseStudy->rejectRevision(1, $this->agent, $this->now)] as $call) {
            try {
                $call();
                self::fail('Forbidden attendue.');
            } catch (Forbidden $e) {
                self::assertSame('Action réservée au compte de Jean.', $e->getMessage());
            }
        }
        self::assertSame($live, $caseStudy->content());
        self::assertSame($revision, $caseStudy->pendingRevision());
        self::assertSame([], $caseStudy->pullEvents());
    }

    public function testApproveOrRejectWithoutRevisionFails(): void
    {
        $caseStudy = $this->published();

        foreach ([fn() => $caseStudy->approveRevision(1, $this->owner, $this->now), fn() => $caseStudy->rejectRevision(1, $this->owner, $this->now)] as $call) {
            try {
                $call();
                self::fail('InvalidCaseStudy attendue.');
            } catch (InvalidCaseStudy $e) {
                self::assertSame([['field' => 'revision', 'message' => 'Aucune révision en attente.']], $e->violations);
            }
        }
        self::assertSame([], $caseStudy->pullEvents());
    }

    public function testUnpublishKeepsPendingRevision(): void
    {
        $caseStudy = $this->withRevision();
        $revision = $caseStudy->pendingRevision();

        $caseStudy->unpublish($this->owner, $this->now);
        self::assertSame($revision, $caseStudy->pendingRevision());

        $caseStudy->publish($this->owner, false, null, $this->now);
        self::assertSame($revision, $caseStudy->pendingRevision());

        $caseStudy->unpublish($this->owner, $this->now);
        $caseStudy->markDeleted($this->owner, $this->now);
        self::assertSame($revision, $caseStudy->pendingRevision());
    }

    public function testApproveOnUnpublishedCaseStudyKeepsFormerSlug(): void
    {
        $caseStudy = $this->withRevision();
        $caseStudy->unpublish($this->owner, $this->now);

        $caseStudy->approveRevision(1, $this->owner, $this->now);

        self::assertSame('titre-revise', $caseStudy->content()->slug->value);
        self::assertSame(['mon-titre'], $caseStudy->formerSlugs());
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
        $caseStudy = $this->withRevision();
        $revision = $caseStudy->pendingRevision();

        $outcome = $caseStudy->edit(['title' => 'Titre révisé'], 1, $this->agent, false, $this->now->modify('+1 hour'));

        self::assertSame(EditOutcome::Unchanged, $outcome);
        self::assertSame($revision, $caseStudy->pendingRevision());
        self::assertSame([], $caseStudy->pullEvents());

    }

    public function testRevisionBackToLiveContentWithdrawsThePendingRevision(): void
    {
        $caseStudy = $this->withRevision();
        $live = $caseStudy->content();

        $outcome = $caseStudy->edit(['title' => 'Mon titre', 'slug' => 'mon-titre'], 1, $this->agent, false, $this->now);

        self::assertSame(EditOutcome::Unchanged, $outcome);
        self::assertNull($caseStudy->pendingRevision());
        self::assertSame($live, $caseStudy->content());
        $event = $this->only($caseStudy);
        self::assertSame('case_study.revision_withdrawn', $event->auditAction());
        self::assertSame('agent-1', $event->actor()->accountId);
        self::assertSame(['authorRole' => 'agent'], $event->auditPayload());

        self::assertSame(EditOutcome::Unchanged, $caseStudy->edit(['title' => 'Mon titre'], 1, $this->owner, true, $this->now));
        self::assertSame([], $caseStudy->pullEvents());
    }

    public function testOwnerDirectEditIsCarriedIntoPendingRevision(): void
    {
        $caseStudy = $this->published();
        $at = $this->now->modify('+1 hour');
        $caseStudy->edit(['body' => "Corps de l'agent"], 1, $this->agent, false, $at);
        $caseStudy->pullEvents();

        $outcome = $caseStudy->edit(['slug' => 'slug-de-jean', 'title' => 'Titre de Jean'], 1, $this->owner, false, $this->now);

        self::assertSame(EditOutcome::Applied, $outcome);
        self::assertSame('slug-de-jean', $caseStudy->content()->slug->value);
        self::assertSame('Un corps', $caseStudy->content()->body);
        self::assertSame(['mon-titre'], $caseStudy->formerSlugs());
        self::assertSame(['fields' => ['slug', 'title'], 'slug' => 'slug-de-jean'], $this->only($caseStudy)->auditPayload());

        $revision = $this->revision($caseStudy);
        self::assertSame('slug-de-jean', $revision->content->slug->value);
        self::assertSame('Titre de Jean', $revision->content->title);
        self::assertSame("Corps de l'agent", $revision->content->body);
        self::assertSame('agent-1', $revision->authorId);
        self::assertSame(ActorRole::Agent, $revision->authorRole);
        self::assertEquals($at, $revision->createdAt);

        $caseStudy->approveRevision(1, $this->owner, $this->now);

        self::assertSame('slug-de-jean', $caseStudy->content()->slug->value);
        self::assertSame('Titre de Jean', $caseStudy->content()->title);
        self::assertSame("Corps de l'agent", $caseStudy->content()->body);
        self::assertSame(['mon-titre'], $caseStudy->formerSlugs());
    }

    public function testOwnerDirectEditKeepsAgentValueOnConflictingField(): void
    {
        $caseStudy = $this->withRevision();

        $caseStudy->edit(['slug' => 'slug-de-jean', 'description' => 'Description de Jean'], 1, $this->owner, false, $this->now);

        self::assertSame('slug-de-jean', $caseStudy->content()->slug->value);
        self::assertSame(['mon-titre'], $caseStudy->formerSlugs());
        $revision = $this->revision($caseStudy);
        self::assertSame('titre-revise', $revision->content->slug->value);
        self::assertSame('Titre révisé', $revision->content->title);
        self::assertSame('Description de Jean', $revision->content->description);

        $caseStudy->approveRevision(1, $this->owner, $this->now);

        self::assertSame('titre-revise', $caseStudy->content()->slug->value);
        self::assertSame('Description de Jean', $caseStudy->content()->description);
        self::assertSame(['mon-titre', 'slug-de-jean'], $caseStudy->formerSlugs());
    }

    public function testOwnerDirectEditMatchingTheRevisionWithdrawsIt(): void
    {
        $caseStudy = $this->withRevision();

        $caseStudy->edit(['title' => 'Titre révisé', 'slug' => 'titre-revise'], 1, $this->owner, false, $this->now);

        self::assertNull($caseStudy->pendingRevision());
        self::assertSame(
            ['case_study.edited', 'case_study.revision_withdrawn'],
            array_map(static fn(\App\Shared\Domain\DomainEvent $e): string => $e instanceof AuditableEvent ? $e->auditAction() : '', $caseStudy->pullEvents()),
        );
    }

    public function testApproveRevalidatesARevisionMadeIncompleteByRebase(): void
    {
        $caseStudy = $this->draft();
        $caseStudy->edit(['coverMediaId' => 'media-1', 'coverAlt' => 'Une image'], 1, $this->owner, false, $this->now);
        $caseStudy->publish($this->owner, false, null, $this->now);
        $caseStudy->edit(['coverMediaId' => 'media-2'], 1, $this->agent, false, $this->now);
        $caseStudy->edit(['coverMediaId' => null, 'coverAlt' => null], 1, $this->owner, false, $this->now);
        $caseStudy->pullEvents();
        $live = $caseStudy->content();
        $revision = $caseStudy->pendingRevision();

        try {
            $caseStudy->approveRevision(1, $this->owner, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame([['field' => 'coverAlt', 'message' => "Décrivez l'image de couverture."]], $e->violations);
        }
        self::assertSame($live, $caseStudy->content());
        self::assertSame($revision, $caseStudy->pendingRevision());
        self::assertSame([], $caseStudy->pullEvents());

        $caseStudy->unpublish($this->owner, $this->now);
        $caseStudy->approveRevision(1, $this->owner, $this->now);
        self::assertSame('media-2', $caseStudy->content()->coverMediaId);
    }

    public function testApproveWithStaleVersionIsRefusedAndChangesNothing(): void
    {
        $caseStudy = $this->withRevision();
        $live = $caseStudy->content();
        $revision = $caseStudy->pendingRevision();

        foreach ([[2, $this->owner], [0, $this->agent]] as [$stale, $actor]) {
            try {
                $caseStudy->approveRevision($stale, $actor, $this->now);
                self::fail('StaleVersion attendue.');
            } catch (StaleVersion) {
            }
        }
        self::assertSame($live, $caseStudy->content());
        self::assertSame($revision, $caseStudy->pendingRevision());
        self::assertSame([], $caseStudy->formerSlugs());
        self::assertSame([], $caseStudy->pullEvents());

        $this->expectException(StaleVersion::class);
        $this->published()->approveRevision(2, $this->owner, $this->now);
    }

    public function testRejectWithStaleVersionIsRefused(): void
    {
        $caseStudy = $this->withRevision();
        $revision = $caseStudy->pendingRevision();

        foreach ([[2, $this->owner], [0, $this->agent]] as [$stale, $actor]) {
            try {
                $caseStudy->rejectRevision($stale, $actor, $this->now);
                self::fail('StaleVersion attendue.');
            } catch (StaleVersion) {
            }
        }
        self::assertSame($revision, $caseStudy->pendingRevision());
        self::assertSame([], $caseStudy->pullEvents());

        $this->expectException(StaleVersion::class);
        $this->published()->rejectRevision(2, $this->owner, $this->now);
    }

    public function testAgentAskingForRevisionOnPublishedCaseStudySavesRevision(): void
    {
        $caseStudy = $this->published();
        $live = $caseStudy->content();

        self::assertSame(EditOutcome::RevisionSaved, $caseStudy->edit(['title' => 'Autre'], 1, $this->agent, true, $this->now));
        self::assertSame($live, $caseStudy->content());
    }

    public function testOwnerDirectEditOnScheduledCaseStudyApplies(): void
    {
        $caseStudy = $this->published($this->now->modify('+1 week'));

        self::assertSame(EditOutcome::Applied, $caseStudy->edit(['title' => 'Autre'], 1, $this->owner, false, $this->now));
        self::assertSame('Autre', $caseStudy->content()->title);
        self::assertNull($caseStudy->pendingRevision());
    }

    public function testNewSlugEqualToFormerSlugRemovesIt(): void
    {
        $caseStudy = $this->published();

        $caseStudy->edit(['slug' => 'deuxieme'], 1, $this->owner, false, $this->now);
        $caseStudy->edit(['slug' => 'troisieme'], 1, $this->owner, false, $this->now);
        self::assertSame(['mon-titre', 'deuxieme'], $caseStudy->formerSlugs());

        $caseStudy->edit(['slug' => 'mon-titre'], 1, $this->owner, false, $this->now);
        self::assertSame(['deuxieme', 'troisieme'], $caseStudy->formerSlugs());

        $caseStudy->edit(['slug' => 'deuxieme'], 1, $this->owner, false, $this->now);
        self::assertSame(['troisieme', 'mon-titre'], $caseStudy->formerSlugs());
    }

    public function testUnpublishedSlugChangeIsRecordedButNeverPublishedOneIsNot(): void
    {
        $unpublished = $this->inStatus('unpublished');
        $unpublished->edit(['slug' => 'autre'], 1, $this->agent, false, $this->now);
        self::assertSame(['mon-titre'], $unpublished->formerSlugs());

        foreach (['draft', 'in_review'] as $status) {
            $caseStudy = $this->inStatus($status);
            $caseStudy->edit(['slug' => 'autre'], 1, $this->agent, false, $this->now);
            self::assertSame('autre', $caseStudy->content()->slug->value);
            self::assertSame([], $caseStudy->formerSlugs(), $status);
        }
    }
}
