<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Revision;

use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Revision\EditOutcome;
use App\Shared\Domain\Revision\PendingRevision;
use App\Shared\Domain\Revision\RevisableContent;
use App\Shared\Domain\Revision\RevisionPending;
use App\Shared\Domain\Revision\RevisionRules;
use PHPUnit\Framework\TestCase;

/**
 * Règles de révision, indépendantes de tout agrégat : un contenu à deux
 * champs suffit à les décrire.
 */
final class RevisionRulesTest extends TestCase
{
    private \DateTimeImmutable $now;
    private Actor $owner;
    private Actor $agent;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-11 10:00:00', new \DateTimeZone('Europe/Paris'));
        $this->owner = new Actor('owner-1', ActorRole::Owner);
        $this->agent = new Actor('agent-1', ActorRole::Agent);
    }

    public function testAgentOnOnlineContentRoutesToRevision(): void
    {
        self::assertTrue(RevisionRules::routesToRevision(true, false, $this->agent, null));
        self::assertTrue(RevisionRules::routesToRevision(true, true, $this->agent, null));
    }

    public function testOwnerOnOnlineContentAppliesUnlessAsked(): void
    {
        self::assertFalse(RevisionRules::routesToRevision(true, false, $this->owner, null));
        self::assertTrue(RevisionRules::routesToRevision(true, true, $this->owner, null));
    }

    public function testOwnerCannotProposeARevisionOverAPendingOne(): void
    {
        $pending = $this->pending(new FakeContent('a2', 'b'));

        // L'agent remplace sa révision ; Jean modifie en direct : les deux restent permis.
        self::assertTrue(RevisionRules::routesToRevision(true, false, $this->agent, $pending));
        self::assertFalse(RevisionRules::routesToRevision(true, false, $this->owner, $pending));
        self::assertFalse(RevisionRules::routesToRevision(false, true, $this->owner, $pending));

        try {
            RevisionRules::routesToRevision(true, true, $this->owner, $pending);
            self::fail('RevisionPending attendu.');
        } catch (RevisionPending $e) {
            self::assertSame('Une révision est déjà en attente : approuvez-la ou refusez-la d\'abord.', $e->getMessage());
            self::assertSame('revision_pending', $e->errorCode());
        }
    }

    public function testOfflineContentNeverRoutesToRevision(): void
    {
        self::assertFalse(RevisionRules::routesToRevision(false, false, $this->agent, null));
        self::assertFalse(RevisionRules::routesToRevision(false, true, $this->agent, null));
        self::assertFalse(RevisionRules::routesToRevision(false, true, $this->owner, null));
    }

    public function testBaseIsThePendingRevisionOnlyForARevision(): void
    {
        $live = new FakeContent('a', 'b');
        $pending = $this->pending(new FakeContent('a2', 'b'));

        self::assertSame($pending->content, RevisionRules::base($live, $pending, true));
        self::assertSame($live, RevisionRules::base($live, $pending, false));
        self::assertSame($live, RevisionRules::base($live, null, true));
    }

    public function testRevisionReplacesPendingAndReportsChangedFields(): void
    {
        $live = new FakeContent('a', 'b');
        $pending = $this->pending(new FakeContent('a2', 'b'));
        $new = new FakeContent('a2', 'b2');

        $step = RevisionRules::edit($live, $pending, $new, true, $this->agent, $this->now);

        self::assertSame(EditOutcome::RevisionSaved, $step->outcome);
        self::assertSame($live, $step->live);
        self::assertNotNull($step->pending);
        self::assertSame($new, $step->pending->content);
        self::assertSame('agent-1', $step->pending->authorId);
        self::assertSame(ActorRole::Agent, $step->pending->authorRole);
        self::assertSame($this->now, $step->pending->createdAt);
        self::assertSame(['a', 'b'], $step->changedFields);
        self::assertFalse($step->withdrawn);
    }

    public function testReturningToLiveContentWithdrawsRevision(): void
    {
        $live = new FakeContent('a', 'b');
        $pending = $this->pending(new FakeContent('a2', 'b'));

        $step = RevisionRules::edit($live, $pending, new FakeContent('a', 'b'), true, $this->agent, $this->now);

        self::assertSame(EditOutcome::Unchanged, $step->outcome);
        self::assertSame($live, $step->live);
        self::assertNull($step->pending);
        self::assertSame([], $step->changedFields);
        self::assertTrue($step->withdrawn);
    }

    public function testReturningToLiveContentWithoutRevisionWithdrawsNothing(): void
    {
        $live = new FakeContent('a', 'b');

        $step = RevisionRules::edit($live, null, new FakeContent('a', 'b'), true, $this->agent, $this->now);

        self::assertSame(EditOutcome::Unchanged, $step->outcome);
        self::assertNull($step->pending);
        self::assertFalse($step->withdrawn);
    }

    public function testNoOpIsUnchangedWithoutWithdrawal(): void
    {
        $live = new FakeContent('a', 'b');
        $pending = $this->pending(new FakeContent('a2', 'b'));

        $revision = RevisionRules::edit($live, $pending, new FakeContent('a2', 'b'), true, $this->agent, $this->now);
        $direct = RevisionRules::edit($live, $pending, new FakeContent('a', 'b'), false, $this->owner, $this->now);

        foreach ([$revision, $direct] as $step) {
            self::assertSame(EditOutcome::Unchanged, $step->outcome);
            self::assertSame($live, $step->live);
            self::assertSame($pending, $step->pending);
            self::assertSame([], $step->changedFields);
            self::assertFalse($step->withdrawn);
        }
    }

    public function testDirectEditAppliesWithoutPendingRevision(): void
    {
        $live = new FakeContent('a', 'b');
        $new = new FakeContent('a', 'b2');

        $step = RevisionRules::edit($live, null, $new, false, $this->owner, $this->now);

        self::assertSame(EditOutcome::Applied, $step->outcome);
        self::assertSame($new, $step->live);
        self::assertNull($step->pending);
        self::assertSame(['b'], $step->changedFields);
        self::assertFalse($step->withdrawn);
    }

    public function testDirectEditRebasesPendingRevision(): void
    {
        $live = new FakeContent('a', 'b');
        $createdAt = new \DateTimeImmutable('2026-12-10 09:00:00');
        $pending = new PendingRevision(new FakeContent('a2', 'b'), 'agent-1', ActorRole::Agent, $createdAt);
        $new = new FakeContent('a3', 'b3');

        $step = RevisionRules::edit($live, $pending, $new, false, $this->owner, $this->now);

        self::assertSame(EditOutcome::Applied, $step->outcome);
        self::assertSame($new, $step->live);
        self::assertSame(['a', 'b'], $step->changedFields);
        self::assertFalse($step->withdrawn);
        self::assertNotNull($step->pending);
        self::assertEquals(new FakeContent('a2', 'b3'), $step->pending->content);
        self::assertSame('agent-1', $step->pending->authorId);
        self::assertSame(ActorRole::Agent, $step->pending->authorRole);
        self::assertSame($createdAt, $step->pending->createdAt);
    }

    public function testDirectEditWithdrawsRevisionThatCaughtUp(): void
    {
        $live = new FakeContent('a', 'b');
        $pending = $this->pending(new FakeContent('a2', 'b'));
        $new = new FakeContent('a2', 'b');

        $step = RevisionRules::edit($live, $pending, $new, false, $this->owner, $this->now);

        self::assertSame(EditOutcome::Applied, $step->outcome);
        self::assertSame($new, $step->live);
        self::assertNull($step->pending);
        self::assertSame(['a'], $step->changedFields);
        self::assertTrue($step->withdrawn);
    }

    public function testAssertOwnerRejectsAgent(): void
    {
        RevisionRules::assertOwner($this->owner);

        $this->expectExceptionObject(Forbidden::ownerOnly());
        RevisionRules::assertOwner($this->agent);
    }

    /**
     * @return PendingRevision<FakeContent>
     */
    private function pending(FakeContent $content): PendingRevision
    {
        return new PendingRevision($content, 'agent-1', ActorRole::Agent, $this->now);
    }
}

/**
 * Contenu minimal à deux champs pour décrire les règles.
 */
final readonly class FakeContent implements RevisableContent
{
    public function __construct(
        public string $a,
        public string $b,
    ) {}

    public function equals(RevisableContent $other): bool
    {
        return [] === $this->changedFields($other);
    }

    public function changedFields(RevisableContent $other): array
    {
        $other = $this->same($other);

        return array_keys(array_filter(['a' => $this->a !== $other->a, 'b' => $this->b !== $other->b]));
    }

    public function rebase(RevisableContent $oldBase, RevisableContent $newBase): static
    {
        $oldBase = $this->same($oldBase);
        $newBase = $this->same($newBase);
        $carried = array_diff($oldBase->changedFields($newBase), $oldBase->changedFields($this));

        return new self(
            \in_array('a', $carried, true) ? $newBase->a : $this->a,
            \in_array('b', $carried, true) ? $newBase->b : $this->b,
        );
    }

    private function same(RevisableContent $other): self
    {
        return $other instanceof self ? $other : throw new \LogicException('Contenu de type inattendu.');
    }
}
