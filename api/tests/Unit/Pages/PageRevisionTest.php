<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pages;

use App\Pages\Domain\InvalidPage;
use App\Pages\Domain\Page;
use App\Pages\Domain\PageContent;
use App\Pages\Domain\PageKey;
use App\Pages\Domain\PageNotFound;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\AuditableEvent;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Revision\EditOutcome;
use App\Shared\Domain\Revision\PendingRevision;
use App\Shared\Domain\Revision\StaleVersion;
use PHPUnit\Framework\TestCase;

/**
 * Une page est toujours en ligne : la modification de l'agent, ou de Jean
 * s'il le demande, devient une révision et ne touche jamais le contenu en ligne.
 */
final class PageRevisionTest extends TestCase
{
    use PageFixtures;

    private \DateTimeImmutable $created;
    private \DateTimeImmutable $now;
    private Actor $owner;
    private Actor $agent;

    protected function setUp(): void
    {
        $this->created = new \DateTimeImmutable('2026-12-01 09:00:00', new \DateTimeZone('Europe/Paris'));
        $this->now = new \DateTimeImmutable('2026-12-11 15:00:00', new \DateTimeZone('Europe/Paris'));
        $this->owner = new Actor('owner-1', ActorRole::Owner);
        $this->agent = new Actor('agent-1', ActorRole::Agent);
    }

    /**
     * Page en ligne avec trois blocs, sans révision ni événement en attente.
     */
    private function page(): Page
    {
        $page = Page::create(PageKey::Offre, $this->created);
        $page->edit(['blocks' => [self::richText(1), self::richText(2), self::richText(3)]], 1, $this->owner, false, $this->created);
        $page->pullEvents();

        return $page;
    }

    /**
     * @return PendingRevision<PageContent>
     */
    private function revision(Page $page): PendingRevision
    {
        $revision = $page->pendingRevision();
        self::assertInstanceOf(PendingRevision::class, $revision);

        return $revision;
    }

    private function only(Page $page): AuditableEvent
    {
        $events = $page->pullEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(AuditableEvent::class, $events[0]);

        return $events[0];
    }

    private function block(int $n): string
    {
        return 'blocks[' . self::id($n) . ']';
    }

    public function testCreatedPageIsEmptyAtVersionOne(): void
    {
        $page = Page::create(PageKey::APropos, $this->created);

        self::assertSame(PageKey::APropos, $page->key());
        self::assertSame(1, $page->version());
        self::assertTrue(new PageContent()->equals($page->content()));
        self::assertNull($page->pendingRevision());
        self::assertSame($this->created, $page->updatedAt());
        self::assertSame([], $page->pullEvents());
    }

    public function testPageKeysAndLabels(): void
    {
        self::assertSame(
            ['accueil' => 'Accueil', 'offre' => 'Offre', 'a-propos' => 'À propos', 'realisations' => 'Réalisations', 'contact' => 'Contact', 'mentions-legales' => 'Mentions légales'],
            array_combine(
                array_map(static fn(PageKey $key): string => $key->value, PageKey::cases()),
                array_map(static fn(PageKey $key): string => $key->label(), PageKey::cases()),
            ),
        );
    }

    public function testNotFoundNamesThePage(): void
    {
        self::assertSame('Page introuvable : a-propos.', PageNotFound::withKey(PageKey::APropos)->getMessage());
    }

    public function testAgentEditBecomesRevisionAndLiveIsUntouched(): void
    {
        $page = $this->page();
        $live = $page->content();

        $outcome = $page->edit(['blocks' => [self::richText(1, 'Proposé'), self::richText(2), self::richText(3)]], 1, $this->agent, false, $this->now);

        self::assertSame(EditOutcome::RevisionSaved, $outcome);
        self::assertSame($live, $page->content());
        $revision = $this->revision($page);
        self::assertSame('Proposé', self::at($revision->content->toArray(), ['blocks', 0, 'body']));
        self::assertSame('agent-1', $revision->authorId);
        self::assertSame(ActorRole::Agent, $revision->authorRole);
        self::assertSame($this->now, $revision->createdAt);
        self::assertSame($this->now, $page->updatedAt());

        $event = $this->only($page);
        self::assertSame('page.revision_saved', $event->auditAction());
        self::assertSame(['fields' => [$this->block(1)], 'authorRole' => 'agent'], $event->auditPayload());
    }

    public function testSecondAgentEditBuildsOnPendingRevision(): void
    {
        $page = $this->page();

        $page->edit(['blocks' => [self::richText(2), self::richText(3), self::richText(1)]], 1, $this->agent, false, $this->now);
        $page->pullEvents();
        $later = $this->now->modify('+1 minute');
        $outcome = $page->edit(['blocks' => [self::richText(2), self::richText(3), self::richText(1, 'Déplacé puis modifié')]], 1, $this->agent, false, $later);

        self::assertSame(EditOutcome::RevisionSaved, $outcome);
        self::assertSame(
            [self::richText(2), self::richText(3), self::richText(1, 'Déplacé puis modifié')],
            $this->revision($page)->content->toArray()['blocks'],
        );
        self::assertSame($later, $this->revision($page)->createdAt);
        self::assertSame([self::richText(1), self::richText(2), self::richText(3)], $page->content()->toArray()['blocks']);
        self::assertSame(['fields' => [$this->block(1)], 'authorRole' => 'agent'], $this->only($page)->auditPayload());

        $page->edit(['description' => 'Décrite'], 1, $this->agent, false, $later);
        self::assertSame('Déplacé puis modifié', self::at($this->revision($page)->content->toArray(), ['blocks', 2, 'body']));
        self::assertSame('Décrite', $this->revision($page)->content->description);
        self::assertSame(['fields' => [$this->block(1), 'description'], 'authorRole' => 'agent'], $this->only($page)->auditPayload());
    }

    public function testOwnerEditAppliesDirectly(): void
    {
        $page = $this->page();

        $outcome = $page->edit(['seoTitle' => 'Offre', 'blocks' => [self::richText(1), self::richText(3)]], 1, $this->owner, false, $this->now);

        self::assertSame(EditOutcome::Applied, $outcome);
        self::assertSame('Offre', $page->content()->seoTitle);
        self::assertSame([self::richText(1), self::richText(3)], $page->content()->toArray()['blocks']);
        self::assertNull($page->pendingRevision());
        self::assertSame($this->now, $page->updatedAt());

        $event = $this->only($page);
        self::assertSame('page.edited', $event->auditAction());
        self::assertSame(['fields' => [$this->block(2), 'seoTitle']], $event->auditPayload());
    }

    public function testOwnerAsRevision(): void
    {
        $page = $this->page();
        $live = $page->content();

        $outcome = $page->edit(['description' => 'À valider'], 1, $this->owner, true, $this->now);

        self::assertSame(EditOutcome::RevisionSaved, $outcome);
        self::assertSame($live, $page->content());
        self::assertSame('À valider', $this->revision($page)->content->description);
        self::assertSame(ActorRole::Owner, $this->revision($page)->authorRole);
        self::assertSame(['fields' => ['description'], 'authorRole' => 'owner'], $this->only($page)->auditPayload());
    }

    public function testOwnerEditRebasesPendingRevision(): void
    {
        $page = $this->page();
        $page->edit(['description' => 'Proposée'], 1, $this->agent, false, $this->now);
        $page->pullEvents();

        $page->edit(['seoTitle' => 'En ligne'], 1, $this->owner, false, $this->now);

        self::assertSame('En ligne', $page->content()->seoTitle);
        self::assertSame('', $page->content()->description);
        self::assertSame('En ligne', $this->revision($page)->content->seoTitle);
        self::assertSame('Proposée', $this->revision($page)->content->description);
    }

    public function testEditBackToLiveContentWithdrawsRevision(): void
    {
        $page = $this->page();
        $page->edit(['description' => 'Proposée'], 1, $this->agent, false, $this->now);
        $page->pullEvents();

        $outcome = $page->edit(['description' => ''], 1, $this->agent, false, $this->now);

        self::assertSame(EditOutcome::Unchanged, $outcome);
        self::assertNull($page->pendingRevision());
        $event = $this->only($page);
        self::assertSame('page.revision_withdrawn', $event->auditAction());
        self::assertSame(['authorRole' => 'agent'], $event->auditPayload());
    }

    public function testUnchangedEditRecordsNothing(): void
    {
        $page = $this->page();

        self::assertSame(EditOutcome::Unchanged, $page->edit(['description' => ''], 1, $this->owner, false, $this->now));
        self::assertSame([], $page->pullEvents());
        self::assertSame($this->created, $page->updatedAt());
    }

    public function testInvalidEditIsRefusedWithEveryViolation(): void
    {
        $page = $this->page();

        try {
            $page->edit(['seoTitle' => str_repeat('a', 71), 'blocks' => [self::richText(1, ' ')]], 1, $this->owner, false, $this->now);
            self::fail('Une modification invalide doit être refusée.');
        } catch (InvalidPage $e) {
            self::assertSame(
                [
                    ['field' => 'seoTitle', 'message' => '70 caractères maximum.'],
                    ['field' => 'blocks[0].body', 'message' => 'Ce champ est obligatoire.'],
                ],
                $e->violations,
            );
            self::assertSame('70 caractères maximum.', $e->getMessage());
        }
        self::assertSame([], $page->pullEvents());
    }

    public function testUnknownBlockTypeIsRefused(): void
    {
        $page = $this->page();

        try {
            $page->edit(['blocks' => [self::with(self::richText(1), ['type'], 'video')]], 1, $this->agent, false, $this->now);
            self::fail('Un type inconnu doit être refusé.');
        } catch (InvalidPage $e) {
            self::assertSame([['field' => 'blocks[0].type', 'message' => 'Type de bloc inconnu.']], $e->violations);
        }
        self::assertNull($page->pendingRevision());
    }

    public function testStaleVersion(): void
    {
        $page = $this->page();

        foreach ([
            static fn(Page $p, Actor $owner, \DateTimeImmutable $at): mixed => $p->edit(['description' => 'x'], 2, $owner, false, $at),
            static function (Page $p, Actor $owner, \DateTimeImmutable $at): void {
                $p->approveRevision(0, $owner, $at);
            },
            static function (Page $p, Actor $owner, \DateTimeImmutable $at): void {
                $p->rejectRevision(2, $owner, $at);
            },
        ] as $call) {
            try {
                $call($page, $this->owner, $this->now);
                self::fail('Une version périmée doit être refusée.');
            } catch (StaleVersion) {
                self::assertSame('', $page->content()->description);
            }
        }
    }

    public function testStaleVersionIsCheckedBeforeValidation(): void
    {
        $this->expectException(StaleVersion::class);

        $this->page()->edit(['seoTitle' => str_repeat('a', 71)], 2, $this->owner, false, $this->now);
    }

    public function testAgentCannotApprove(): void
    {
        $page = $this->page();
        $page->edit(['description' => 'Proposée'], 1, $this->agent, false, $this->now);
        $page->pullEvents();

        foreach ([
            static function (Page $p, Actor $agent, \DateTimeImmutable $at): void {
                $p->approveRevision(1, $agent, $at);
            },
            static function (Page $p, Actor $agent, \DateTimeImmutable $at): void {
                $p->rejectRevision(1, $agent, $at);
            },
        ] as $call) {
            try {
                $call($page, $this->agent, $this->now);
                self::fail("L'agent ne décide pas d'une révision.");
            } catch (Forbidden) {
                self::assertInstanceOf(PendingRevision::class, $page->pendingRevision());
            }
        }
        self::assertSame([], $page->pullEvents());
    }

    public function testApproveReplacesLiveContent(): void
    {
        $page = $this->page();
        $page->edit(['description' => 'Proposée', 'blocks' => [self::richText(3), self::richText(1), self::richText(2)]], 1, $this->agent, false, $this->now);
        $page->pullEvents();
        $later = $this->now->modify('+1 hour');

        $page->approveRevision(1, $this->owner, $later);

        self::assertSame('Proposée', $page->content()->description);
        self::assertSame([self::richText(3), self::richText(1), self::richText(2)], $page->content()->toArray()['blocks']);
        self::assertNull($page->pendingRevision());
        self::assertSame($later, $page->updatedAt());
        $event = $this->only($page);
        self::assertSame('page.revision_approved', $event->auditAction());
        self::assertSame(['fields' => [$this->block(3), 'description']], $event->auditPayload());
    }

    public function testRejectKeepsLiveContent(): void
    {
        $page = $this->page();
        $live = $page->content();
        $page->edit(['description' => 'Proposée'], 1, $this->agent, false, $this->now);
        $page->pullEvents();

        $page->rejectRevision(1, $this->owner, $this->now);

        self::assertSame($live, $page->content());
        self::assertNull($page->pendingRevision());
        $event = $this->only($page);
        self::assertSame('page.revision_rejected', $event->auditAction());
        self::assertSame(['fields' => ['description']], $event->auditPayload());
    }

    public function testDecidingWithoutRevisionIsRefused(): void
    {
        $page = $this->page();

        foreach ([
            static function (Page $p, Actor $owner, \DateTimeImmutable $at): void {
                $p->approveRevision(1, $owner, $at);
            },
            static function (Page $p, Actor $owner, \DateTimeImmutable $at): void {
                $p->rejectRevision(1, $owner, $at);
            },
        ] as $call) {
            try {
                $call($page, $this->owner, $this->now);
                self::fail('Aucune révision en attente.');
            } catch (InvalidPage $e) {
                self::assertSame([['field' => 'revision', 'message' => 'Aucune révision en attente.']], $e->violations);
            }
        }
    }

    public function testEveryWriteRecordsAuditableEventWithActor(): void
    {
        $page = $this->page();
        $steps = [
            ['page.edited', $this->owner, fn(): mixed => $page->edit(['description' => 'Un'], 1, $this->owner, false, $this->now)],
            ['page.revision_saved', $this->agent, fn(): mixed => $page->edit(['description' => 'Deux'], 1, $this->agent, false, $this->now)],
            ['page.revision_rejected', $this->owner, function () use ($page): void {
                $page->rejectRevision(1, $this->owner, $this->now);
            }],
            ['page.revision_saved', $this->owner, fn(): mixed => $page->edit(['description' => 'Trois'], 1, $this->owner, true, $this->now)],
            ['page.revision_approved', $this->owner, function () use ($page): void {
                $page->approveRevision(1, $this->owner, $this->now);
            }],
            ['page.revision_saved', $this->agent, fn(): mixed => $page->edit(['description' => 'Quatre'], 1, $this->agent, false, $this->now)],
            ['page.revision_withdrawn', $this->agent, fn(): mixed => $page->edit(['description' => 'Trois'], 1, $this->agent, false, $this->now)],
        ];

        foreach ($steps as [$action, $actor, $write]) {
            $write();
            $event = $this->only($page);
            self::assertSame($action, $event->auditAction());
            self::assertSame($actor, $event->actor());
            self::assertSame('page', $event->auditSubjectType());
            self::assertSame('offre', $event->auditSubjectId());
            self::assertSame($this->now, $event->occurredAt());
        }
    }
}
