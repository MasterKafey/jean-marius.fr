<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portfolio;

use App\Portfolio\Domain\CaseStudy;
use App\Portfolio\Domain\CaseStudyContent;
use App\Portfolio\Domain\CaseStudyEvent;
use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\Figure;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\AuditableEvent;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Shared\Domain\Slug;
use PHPUnit\Framework\TestCase;

final class CaseStudyLifecycleTest extends TestCase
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

    private function draft(?CaseStudyContent $content = null): CaseStudy
    {
        $caseStudy = CaseStudy::create('cs-1', $content ?? $this->complete(), $this->agent, $this->now);
        $caseStudy->pullEvents();

        return $caseStudy;
    }

    private function published(): CaseStudy
    {
        $caseStudy = $this->draft();
        $caseStudy->publish($this->owner, false, null, $this->now);
        $caseStudy->pullEvents();

        return $caseStudy;
    }

    public function testCreateStartsAsDraftAtVersionOne(): void
    {
        $caseStudy = CaseStudy::create('cs-1', $this->complete(), $this->agent, $this->now);

        self::assertSame('cs-1', $caseStudy->id());
        self::assertSame(PublicationStatus::Draft, $caseStudy->status());
        self::assertSame(1, $caseStudy->version());
        self::assertNull($caseStudy->publishedAt());
        self::assertSame([], $caseStudy->formerSlugs());
        self::assertSame('mon-titre', $caseStudy->content()->slug->value);
    }

    public function testCreateAcceptsIncompleteDraftButRefusesInvalidContent(): void
    {
        $incomplete = new CaseStudyContent('Titre', Slug::fromString('titre'));
        self::assertSame(PublicationStatus::Draft, CaseStudy::create('a', $incomplete, $this->agent, $this->now)->status());

        $this->expectException(InvalidCaseStudy::class);
        CaseStudy::create('a', new CaseStudyContent('', Slug::fromString('titre')), $this->agent, $this->now);
    }

    public function testAgentCannotPublishWhenSettingIsOff(): void
    {
        $caseStudy = $this->draft();

        $this->expectException(Forbidden::class);
        $caseStudy->publish($this->agent, false, null, $this->now);
    }

    public function testAgentCannotPublishBeforeCheckingCompleteness(): void
    {
        $caseStudy = $this->draft(new CaseStudyContent('Titre', Slug::fromString('titre')));

        $this->expectException(Forbidden::class);
        $caseStudy->publish($this->agent, false, null, $this->now);
    }

    public function testAgentCanPublishWhenSettingIsOn(): void
    {
        $caseStudy = $this->draft();

        $caseStudy->publish($this->agent, true, null, $this->now);

        self::assertSame(PublicationStatus::Published, $caseStudy->status());
        self::assertEquals($this->now, $caseStudy->publishedAt());
    }

    public function testOwnerPublishesWithFutureDateIsScheduled(): void
    {
        $caseStudy = $this->draft();
        $future = $this->now->modify('+1 day');

        $caseStudy->publish($this->owner, false, $future, $this->now);

        self::assertSame(PublicationStatus::Published, $caseStudy->status());
        self::assertFalse($caseStudy->isVisibleAt($future->modify('-1 minute')));
        self::assertTrue($caseStudy->isVisibleAt($future));
        self::assertTrue($caseStudy->isVisibleAt($future->modify('+1 minute')));
    }

    public function testPublishWithPastDateBackdates(): void
    {
        $caseStudy = $this->draft();
        $past = $this->now->modify('-2 years');

        $caseStudy->publish($this->owner, false, $past, $this->now);

        self::assertEquals($past, $caseStudy->publishedAt());
        self::assertTrue($caseStudy->isVisibleAt($this->now));
    }

    public function testNonPublishedCaseStudyIsNeverVisible(): void
    {
        self::assertFalse($this->draft()->isVisibleAt($this->now->modify('+10 years')));
    }

    public function testPublishIncompleteCaseStudyFails(): void
    {
        $caseStudy = $this->draft(new CaseStudyContent('Titre', Slug::fromString('titre'), coverMediaId: 'media-1'));

        try {
            $caseStudy->publish($this->owner, false, null, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame(
                ['description', 'summary', 'body', 'coverAlt'],
                array_column($e->violations, 'field'),
            );
        }
        self::assertSame(PublicationStatus::Draft, $caseStudy->status());
        self::assertSame([], $caseStudy->pullEvents());
    }

    public function testSubmitForReviewRequiresCompleteCaseStudy(): void
    {
        $caseStudy = $this->draft(new CaseStudyContent('Titre', Slug::fromString('titre')));

        $this->expectException(InvalidCaseStudy::class);
        $caseStudy->submitForReview($this->agent, $this->now);
    }

    public function testSubmitForReviewThenBackToDraft(): void
    {
        $caseStudy = $this->draft();

        $caseStudy->submitForReview($this->agent, $this->now);
        self::assertSame(PublicationStatus::InReview, $caseStudy->status());

        $caseStudy->backToDraft($this->owner, $this->now);
        self::assertSame(PublicationStatus::Draft, $caseStudy->status());
    }

    public function testPublishFromReviewKeepsFirstPublicationDateAfterUnpublish(): void
    {
        $caseStudy = $this->draft();
        $caseStudy->submitForReview($this->agent, $this->now);
        $first = $this->now->modify('-1 day');
        $caseStudy->publish($this->owner, false, $first, $this->now);
        $caseStudy->unpublish($this->owner, $this->now);

        self::assertSame(PublicationStatus::Unpublished, $caseStudy->status());
        self::assertFalse($caseStudy->isVisibleAt($this->now));

        $caseStudy->publish($this->owner, false, null, $this->now->modify('+1 hour'));

        self::assertEquals($first, $caseStudy->publishedAt());
        self::assertSame(PublicationStatus::Published, $caseStudy->status());
    }

    public function testRepublishWithExplicitDateOverridesPreviousOne(): void
    {
        $caseStudy = $this->published();
        $caseStudy->unpublish($this->owner, $this->now);
        $new = $this->now->modify('+3 days');

        $caseStudy->publish($this->owner, false, $new, $this->now);

        self::assertEquals($new, $caseStudy->publishedAt());
    }

    public function testOnlyOwnerUnpublishes(): void
    {
        $caseStudy = $this->published();

        try {
            $caseStudy->unpublish($this->agent, $this->now);
            self::fail('Forbidden attendue.');
        } catch (Forbidden) {
            self::assertSame(PublicationStatus::Published, $caseStudy->status());
        }

        $caseStudy->unpublish($this->owner, $this->now);
        self::assertSame(PublicationStatus::Unpublished, $caseStudy->status());
    }

    public function testBackToDraftFromUnpublishedIsRefused(): void
    {
        $caseStudy = $this->published();
        $caseStudy->unpublish($this->owner, $this->now);
        $caseStudy->pullEvents();

        $this->assertRefused(fn(CaseStudy $a) => $a->backToDraft($this->owner, $this->now), $caseStudy);
    }

    public function testAgentCannotRepublishUnpublishedCaseStudy(): void
    {
        $caseStudy = $this->published();
        $caseStudy->unpublish($this->owner, $this->now);

        try {
            $caseStudy->publish($this->agent, true, null, $this->now);
            self::fail('Forbidden attendue.');
        } catch (Forbidden $e) {
            self::assertSame('Action réservée au compte de Jean.', $e->getMessage());
        }
        self::assertSame(PublicationStatus::Unpublished, $caseStudy->status());
    }

    public function testRepublishIgnoresPreviousDateInTheFuture(): void
    {
        $caseStudy = $this->draft();
        $caseStudy->publish($this->owner, false, $this->now->modify('+1 week'), $this->now);
        $caseStudy->unpublish($this->owner, $this->now);

        $caseStudy->publish($this->owner, false, null, $this->now);

        self::assertEquals($this->now, $caseStudy->publishedAt());
    }

    public function testRepublishReusesPreviousDateEqualToNow(): void
    {
        $caseStudy = $this->draft();
        $caseStudy->publish($this->owner, false, $this->now, $this->now);
        $caseStudy->unpublish($this->owner, $this->now);

        $caseStudy->publish($this->owner, false, null, $this->now);

        self::assertEquals($this->now, $caseStudy->publishedAt());
        self::assertSame(PublicationStatus::Published, $caseStudy->status());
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
        $caseStudy = $this->inStatus($status);
        $before = $caseStudy->status();
        $call = match ($action) {
            default => throw new \LogicException('Action inconnue : ' . $action),
            'submit' => fn() => $caseStudy->submitForReview($this->agent, $this->now),
            'back' => fn() => $caseStudy->backToDraft($this->owner, $this->now),
            'publishOwner' => fn() => $caseStudy->publish($this->owner, false, null, $this->now),
            'publishAgent' => fn() => $caseStudy->publish($this->agent, true, null, $this->now),
            'publishAgentOff' => fn() => $caseStudy->publish($this->agent, false, null, $this->now),
            'unpublishOwner' => fn() => $caseStudy->unpublish($this->owner, $this->now),
            'unpublishAgent' => fn() => $caseStudy->unpublish($this->agent, $this->now),
        };

        if ('ok' === $expected) {
            $call();
            self::assertNotSame($before, $caseStudy->status());
            self::assertCount(1, $caseStudy->pullEvents());

            return;
        }
        try {
            $call();
            self::fail('Exception attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame('illegal', $expected);
            self::assertSame('status', $e->violations[0]['field']);
        } catch (Forbidden $e) {
            self::assertSame($expected, $e->getMessage());
        }
        self::assertSame($before, $caseStudy->status());
        self::assertSame([], $caseStudy->pullEvents());
    }

    private function inStatus(string $status): CaseStudy
    {
        $caseStudy = $this->draft();
        if ('in_review' === $status) {
            $caseStudy->submitForReview($this->agent, $this->now);
        } elseif ('published' === $status || 'unpublished' === $status) {
            $caseStudy->publish($this->owner, false, null, $this->now);
        }
        if ('unpublished' === $status) {
            $caseStudy->unpublish($this->owner, $this->now);
        }
        $caseStudy->pullEvents();

        return $caseStudy;
    }

    public function testDeletePublishedCaseStudyIsRefused(): void
    {
        $caseStudy = $this->published();

        try {
            $caseStudy->markDeleted($this->owner, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame([['field' => 'status', 'message' => "Dépubliez l'étude de cas avant de la supprimer."]], $e->violations);
        }
        self::assertSame([], $caseStudy->pullEvents());
    }

    public function testAgentCannotDelete(): void
    {
        $caseStudy = $this->draft();

        $this->expectException(Forbidden::class);
        $caseStudy->markDeleted($this->agent, $this->now);
    }

    public function testOwnerDeletesDraftAndUnpublished(): void
    {
        $draft = $this->draft();
        $draft->markDeleted($this->owner, $this->now);
        self::assertSame('case_study.deleted', $this->only($draft)->auditAction());

        $caseStudy = $this->published();
        $caseStudy->unpublish($this->owner, $this->now);
        $caseStudy->pullEvents();
        $caseStudy->markDeleted($this->owner, $this->now);
        self::assertSame('case_study.deleted', $this->only($caseStudy)->auditAction());
    }

    public function testEveryTransitionRecordsAnAuditableEventWithActor(): void
    {
        $at = $this->now->modify('+5 minutes');
        $caseStudy = CaseStudy::create('cs-1', $this->complete(), $this->agent, $this->now);
        $caseStudy->submitForReview($this->agent, $this->now);
        $caseStudy->backToDraft($this->owner, $this->now);
        $caseStudy->publish($this->owner, false, $at, $this->now);
        $caseStudy->unpublish($this->owner, $this->now);
        $caseStudy->markDeleted($this->owner, $at);

        $events = $caseStudy->pullEvents();

        self::assertSame([], $caseStudy->pullEvents());
        self::assertSame(
            [
                'case_study.created',
                'case_study.submitted_for_review',
                'case_study.sent_back_to_draft',
                'case_study.published',
                'case_study.unpublished',
                'case_study.deleted',
            ],
            array_map(static fn(\App\Shared\Domain\DomainEvent $e): string => $e instanceof AuditableEvent ? $e->auditAction() : '', $events),
        );
        $actors = [];
        foreach ($events as $event) {
            self::assertInstanceOf(CaseStudyEvent::class, $event);
            self::assertSame('case_study', $event->auditSubjectType());
            self::assertSame('cs-1', $event->auditSubjectId());
            self::assertSame(['slug' => 'mon-titre', 'title' => 'Mon titre'], array_diff_key($event->auditPayload(), ['publishedAt' => 1]));
            $actors[] = $event->actor()->accountId;
        }
        self::assertSame(['agent-1', 'agent-1', 'owner-1', 'owner-1', 'owner-1', 'owner-1'], $actors);
        self::assertEquals($this->now, $events[0]->occurredAt());
        self::assertEquals($at, $events[5]->occurredAt());
        self::assertInstanceOf(CaseStudyEvent::class, $events[3]);
        self::assertInstanceOf(CaseStudyEvent::class, $events[0]);
        self::assertSame($at->format(\DATE_ATOM), $events[3]->auditPayload()['publishedAt']);
        self::assertArrayNotHasKey('publishedAt', $events[0]->auditPayload());
    }

    public function testIllegalTransitionsAreRefused(): void
    {
        $this->assertRefused(fn(CaseStudy $a) => $a->publish($this->owner, false, null, $this->now), $this->published());
        $this->assertRefused(fn(CaseStudy $a) => $a->backToDraft($this->owner, $this->now), $this->published());
        $this->assertRefused(fn(CaseStudy $a) => $a->submitForReview($this->agent, $this->now), $this->published());
        $this->assertRefused(fn(CaseStudy $a) => $a->backToDraft($this->owner, $this->now), $this->draft());

        $inReview = $this->draft();
        $inReview->submitForReview($this->agent, $this->now);
        $this->assertRefused(fn(CaseStudy $a) => $a->submitForReview($this->agent, $this->now), $inReview);

        $this->assertRefused(fn(CaseStudy $a) => $a->unpublish($this->owner, $this->now), $this->draft());
    }

    public function testCreatedAtIsFixedAndUpdatedAtFollowsEveryChange(): void
    {
        $caseStudy = CaseStudy::create('cs-1', $this->complete(), $this->agent, $this->now);
        self::assertSame($this->now, $caseStudy->createdAt());
        self::assertSame($this->now, $caseStudy->updatedAt());

        $steps = [
            fn(\DateTimeImmutable $at) => $caseStudy->submitForReview($this->agent, $at),
            fn(\DateTimeImmutable $at) => $caseStudy->backToDraft($this->owner, $at),
            fn(\DateTimeImmutable $at): \App\Shared\Domain\Revision\EditOutcome => $caseStudy->edit(['body' => 'Autre corps'], $caseStudy->version(), $this->agent, false, $at),
            fn(\DateTimeImmutable $at) => $caseStudy->publish($this->owner, false, null, $at),
            fn(\DateTimeImmutable $at): \App\Shared\Domain\Revision\EditOutcome => $caseStudy->edit(['title' => 'Révision'], $caseStudy->version(), $this->agent, false, $at),
            fn(\DateTimeImmutable $at) => $caseStudy->rejectRevision($caseStudy->version(), $this->owner, $at),
            fn(\DateTimeImmutable $at): \App\Shared\Domain\Revision\EditOutcome => $caseStudy->edit(['title' => 'Révision'], $caseStudy->version(), $this->agent, false, $at),
            fn(\DateTimeImmutable $at): \App\Shared\Domain\Revision\EditOutcome => $caseStudy->edit(['title' => 'Mon titre'], $caseStudy->version(), $this->agent, false, $at),
            fn(\DateTimeImmutable $at): \App\Shared\Domain\Revision\EditOutcome => $caseStudy->edit(['title' => 'Révision'], $caseStudy->version(), $this->agent, false, $at),
            fn(\DateTimeImmutable $at) => $caseStudy->approveRevision($caseStudy->version(), $this->owner, $at),
            fn(\DateTimeImmutable $at) => $caseStudy->unpublish($this->owner, $at),
        ];
        foreach ($steps as $minutes => $step) {
            $at = $this->now->modify(\sprintf('+%d minutes', $minutes + 1));
            $step($at);
            self::assertSame($at, $caseStudy->updatedAt(), \sprintf('Étape %d', $minutes));
        }
        self::assertSame($this->now, $caseStudy->createdAt());
    }

    public function testMalformedSlugDoesNotHideOtherViolations(): void
    {
        $caseStudy = $this->published();

        try {
            $caseStudy->edit(['slug' => 'Pas Bon', 'title' => str_repeat('t', 121), 'description' => ''], $caseStudy->version(), $this->owner, false, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame([
                ['field' => 'slug', 'message' => 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.'],
                ['field' => 'title', 'message' => '120 caractères maximum.'],
                ['field' => 'description', 'message' => 'La description est obligatoire pour publier.'],
            ], $e->violations);
        }
        self::assertSame('Mon titre', $caseStudy->content()->title);
        self::assertSame([], $caseStudy->pullEvents());
    }

    public function testMalformedSlugAloneIsReported(): void
    {
        $caseStudy = $this->draft();

        try {
            $caseStudy->edit(['slug' => '-'], $caseStudy->version(), $this->owner, false, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame([['field' => 'slug', 'message' => 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.']], $e->violations);
        }
    }

    public function testNoChangeAndDeletionLeaveUpdatedAt(): void
    {
        $caseStudy = $this->draft();
        $later = $this->now->modify('+1 hour');

        $caseStudy->edit(['title' => 'Mon titre'], $caseStudy->version(), $this->agent, false, $later);
        $caseStudy->markDeleted($this->owner, $later);

        self::assertSame($this->now, $caseStudy->updatedAt());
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

    private function only(CaseStudy $caseStudy): AuditableEvent
    {
        $events = $caseStudy->pullEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(AuditableEvent::class, $events[0]);

        return $events[0];
    }

    private function assertRefused(callable $action, CaseStudy $caseStudy): void
    {
        $caseStudy->pullEvents();
        $status = $caseStudy->status();
        try {
            $action($caseStudy);
            self::fail('Transition illégale acceptée.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame('status', $e->violations[0]['field']);
        }
        self::assertSame($status, $caseStudy->status());
        self::assertSame([], $caseStudy->pullEvents());
    }

    public function testTransitionMessagesNameTheCaseStudy(): void
    {
        try {
            $this->draft()->backToDraft($this->owner, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame([['field' => 'status', 'message' => "Action impossible : l'étude de cas est « Brouillon »."]], $e->violations);
            self::assertSame("Action impossible : l'étude de cas est « Brouillon ».", $e->getMessage());
        }

        try {
            $this->published()->approveRevision(1, $this->owner, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame([['field' => 'revision', 'message' => 'Aucune révision en attente.']], $e->violations);
        }

        try {
            CaseStudy::create('a', new CaseStudyContent('', Slug::fromString('titre')), $this->agent, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame([['field' => 'title', 'message' => 'Le titre est obligatoire.']], $e->violations);
        }
    }

    public function testFigureDateIsCheckedAgainstTheEditDate(): void
    {
        $tomorrow = new Figure(1142, 'Comptes', '2026-12-11');
        $future = [['field' => 'figures[0].asOf', 'message' => 'La date ne peut pas être dans le futur.']];

        try {
            CaseStudy::create('a', $this->complete()->withChanges(['figures' => [$tomorrow]]), $this->agent, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame($future, $e->violations);
        }

        $caseStudy = $this->draft();
        try {
            $caseStudy->edit(['figures' => [$tomorrow->toArray()]], 1, $this->agent, false, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame($future, $e->violations);
        }
        self::assertSame([], $caseStudy->content()->figures);

        // Le lendemain, la même date est acceptée.
        $caseStudy->edit(['figures' => [$tomorrow->toArray()]], 1, $this->agent, false, $this->now->modify('+1 day'));
        self::assertEquals([$tomorrow], $caseStudy->content()->figures);
        $caseStudy->publish($this->owner, false, null, $this->now->modify('+1 day'));
        self::assertSame(PublicationStatus::Published, $caseStudy->status());
    }

    public function testNotFoundNamesTheCaseStudy(): void
    {
        $e = CaseStudyNotFound::withId('cs-9');

        self::assertSame('Étude de cas introuvable : cs-9.', $e->getMessage());
    }

    public function testMalformedSlugIsReportedAsCaseStudyViolation(): void
    {
        $caseStudy = $this->draft();

        try {
            $caseStudy->edit(['slug' => 'Pas Bon', 'summary' => str_repeat('r', 301)], 1, $this->owner, false, $this->now);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame([
                ['field' => 'slug', 'message' => 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.'],
                ['field' => 'summary', 'message' => '300 caractères maximum.'],
            ], $e->violations);
        }
    }
}
