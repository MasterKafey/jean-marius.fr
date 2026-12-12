<?php

declare(strict_types=1);

namespace App\Tests\Unit\Reviews;

use App\Reviews\Domain\InvalidReview;
use App\Reviews\Domain\Review;
use App\Reviews\Domain\ReviewContent;
use App\Reviews\Domain\ReviewEvent;
use App\Reviews\Domain\ReviewNotFound;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\AuditableEvent;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Revision\StaleVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReviewTest extends TestCase
{
    private const string ID = '0190aaaa-0000-7000-8000-000000000001';

    private \DateTimeImmutable $createdAt;
    private \DateTimeImmutable $later;

    protected function setUp(): void
    {
        $this->createdAt = new \DateTimeImmutable('2026-12-10 09:00:00+01:00');
        $this->later = new \DateTimeImmutable('2026-12-10 10:00:00+01:00');
    }

    private static function owner(): Actor
    {
        return new Actor('owner-id', ActorRole::Owner);
    }

    private static function agent(): Actor
    {
        return new Actor('agent-id', ActorRole::Agent);
    }

    private function review(?Actor $actor = null): Review
    {
        $content = ReviewContent::fromArray([
            'text' => 'Très bon travail.',
            'author' => 'Claire',
            'authorRole' => 'CTO',
            'source' => 'malt',
            'sourceUrl' => 'https://www.malt.fr/profile/claire',
            'rating' => 5,
            'receivedOn' => '2026-11-02',
        ], $this->createdAt);

        return Review::create(self::ID, $content, $actor ?? self::agent(), $this->createdAt);
    }

    private function selectedReview(): Review
    {
        $review = $this->review();
        $review->select(1, self::owner(), $this->createdAt);
        $review->pullEvents();

        return $review;
    }

    /**
     * @param list<\App\Shared\Domain\DomainEvent> $events
     *
     * @return list<array{action: string, role: string, payload: array<string, mixed>}>
     */
    private function audit(array $events): array
    {
        return array_map(static function (mixed $event): array {
            self::assertInstanceOf(AuditableEvent::class, $event);
            self::assertSame('review', $event->auditSubjectType());
            self::assertSame(self::ID, $event->auditSubjectId());

            return ['action' => $event->auditAction(), 'role' => $event->actor()->role->value, 'payload' => $event->auditPayload()];
        }, $events);
    }

    public function testCreateRecordsAnUnselectedReview(): void
    {
        $review = $this->review();

        self::assertSame(self::ID, $review->id());
        self::assertFalse($review->isSelected());
        self::assertSame(1, $review->version());
        self::assertSame('Claire', $review->content()->author);
        self::assertSame($this->createdAt, $review->createdAt());
        self::assertSame($this->createdAt, $review->updatedAt());

        $events = $review->pullEvents();
        self::assertSame([['action' => 'review.created', 'role' => 'agent', 'payload' => ['author' => 'Claire', 'source' => 'malt']]], $this->audit($events));
        self::assertInstanceOf(ReviewEvent::class, $events[0]);
        self::assertSame($this->createdAt, $events[0]->occurredAt());
    }

    /**
     * @return iterable<string, array{Actor}>
     */
    public static function bothRoles(): iterable
    {
        yield 'Jean' => [self::owner()];
        yield 'agent' => [self::agent()];
    }

    public function testOwnerSelectsImmediately(): void
    {
        $review = $this->review();
        $review->pullEvents();

        $review->select(1, self::owner(), $this->later);

        self::assertTrue($review->isSelected());
        self::assertSame($this->later, $review->updatedAt());
        self::assertSame([['action' => 'review.selected', 'role' => 'owner', 'payload' => ['author' => 'Claire', 'source' => 'malt']]], $this->audit($review->pullEvents()));
    }

    public function testAgentCannotSelect(): void
    {
        $review = $this->review();
        $review->pullEvents();

        try {
            $review->select(1, self::agent(), $this->later);
            self::fail('Forbidden attendu.');
        } catch (Forbidden $e) {
            self::assertSame('Action réservée au compte de Jean.', $e->getMessage());
        }

        self::assertFalse($review->isSelected());
        self::assertSame($this->createdAt, $review->updatedAt());
        self::assertSame([], $review->pullEvents());

        // Même sur un avis déjà affiché : le droit est vérifié avant l'état.
        $review->select(1, self::owner(), $this->later);
        $review->pullEvents();
        $this->expectException(Forbidden::class);
        $review->select(1, self::agent(), $this->later);
    }

    #[DataProvider('bothRoles')]
    public function testBothRolesUnselectImmediately(Actor $actor): void
    {
        $review = $this->selectedReview();

        $review->unselect(1, $actor, $this->later);

        self::assertFalse($review->isSelected());
        self::assertSame($this->later, $review->updatedAt());
        self::assertSame([['action' => 'review.unselected', 'role' => $actor->role->value, 'payload' => ['author' => 'Claire', 'source' => 'malt']]], $this->audit($review->pullEvents()));
    }

    public function testSelectingTwiceOrUnselectingAnUnselectedReviewIsANoOp(): void
    {
        $review = $this->review();
        $review->pullEvents();

        $review->unselect(1, self::agent(), $this->later);
        self::assertFalse($review->isSelected());
        self::assertSame([], $review->pullEvents());
        self::assertSame($this->createdAt, $review->updatedAt());

        $review->select(1, self::owner(), $this->later);
        $review->pullEvents();
        $review->select(1, self::owner(), $this->later->modify('+1 hour'));
        self::assertTrue($review->isSelected());
        self::assertSame([], $review->pullEvents());
        self::assertSame($this->later, $review->updatedAt());
    }

    #[DataProvider('bothRoles')]
    public function testEditAnUnselectedReview(Actor $actor): void
    {
        $review = $this->review();
        $review->pullEvents();

        $review->edit(['text' => 'Excellent.', 'author' => 'Claire D.', 'rating' => 4], 1, $actor, $this->later);

        self::assertSame('Excellent.', $review->content()->text);
        self::assertSame('Claire D.', $review->content()->author);
        self::assertSame(4, $review->content()->rating);
        self::assertSame($this->later, $review->updatedAt());
        self::assertSame(
            [['action' => 'review.edited', 'role' => $actor->role->value, 'payload' => ['author' => 'Claire D.', 'source' => 'malt', 'fields' => ['author', 'rating', 'text']]]],
            $this->audit($review->pullEvents()),
        );
    }

    public function testEditWithoutRealChangeRecordsNothing(): void
    {
        $review = $this->review();
        $review->pullEvents();

        $review->edit(['text' => '  Très bon travail. ', 'rating' => 5], 1, self::agent(), $this->later);

        self::assertSame([], $review->pullEvents());
        self::assertSame($this->createdAt, $review->updatedAt());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function protectedChanges(): iterable
    {
        yield 'texte' => [['text' => 'Autre texte.']];
        yield 'auteur' => [['author' => 'Paul']];
        yield 'rôle' => [['authorRole' => 'CEO']];
        yield 'rôle retiré' => [['authorRole' => null]];
        yield 'avec d\'autres champs' => [['rating' => 4, 'text' => 'Autre texte.']];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('protectedChanges')]
    public function testAgentCannotChangeAnyFieldOfASelectedReview(array $changes): void
    {
        $review = $this->selectedReview();

        try {
            $review->edit($changes, 1, self::agent(), $this->later);
            self::fail('Forbidden attendu.');
        } catch (Forbidden $e) {
            self::assertSame('Action réservée au compte de Jean.', $e->getMessage());
        }

        self::assertSame('Très bon travail.', $review->content()->text);
        self::assertSame('CTO', $review->content()->authorRole);
        self::assertSame('https://www.malt.fr/profile/claire', $review->content()->sourceUrl);
        self::assertSame(5, $review->content()->rating);
        self::assertSame('2026-11-02', $review->content()->receivedOn?->format('Y-m-d'));
        self::assertSame([], $review->pullEvents());
    }

    public function testAgentCannotPutRewrittenWordsBackOnTheSite(): void
    {
        $review = $this->selectedReview();

        // Retirer puis réécrire reste permis ; remettre l'avis en ligne, non.
        $review->unselect(1, self::agent(), $this->later);
        $review->edit(['text' => 'Réécrit par l\'agent.'], 1, self::agent(), $this->later);

        try {
            $review->select(1, self::agent(), $this->later);
            self::fail('Forbidden attendu.');
        } catch (Forbidden) {
            self::assertFalse($review->isSelected());
        }
    }

    public function testAgentCanResendTheSameContentOfASelectedReview(): void
    {
        $review = $this->selectedReview();

        $review->edit(
            ['text' => 'Très bon travail.', 'author' => ' Claire ', 'authorRole' => 'CTO', 'source' => 'malt', 'sourceUrl' => 'https://www.malt.fr/profile/claire', 'rating' => 5, 'receivedOn' => '2026-11-02'],
            1,
            self::agent(),
            $this->later,
        );

        self::assertTrue($review->isSelected());
        self::assertSame([], $review->pullEvents());
    }

    public function testCrlfLineEndingsAreTheSameContent(): void
    {
        $content = ReviewContent::fromArray([
            'text' => "Très bon travail.\nClair et rapide.",
            'author' => 'Claire',
            'source' => 'malt',
            'sourceUrl' => 'https://www.malt.fr/profile/claire',
        ], $this->createdAt);
        $review = Review::create(self::ID, $content, self::agent(), $this->createdAt);
        $review->select(1, self::owner(), $this->createdAt);
        $review->pullEvents();

        // Un formulaire envoie les fins de ligne d'une zone de texte en CRLF.
        $review->edit(['text' => "Très bon travail.\r\nClair et rapide.\r\n"], 1, self::agent(), $this->later);
        self::assertSame([], $review->pullEvents());

        $review->edit(['text' => "Très bon travail.\rClair et rapide."], 1, self::agent(), $this->later);
        self::assertSame([], $review->pullEvents());
        self::assertSame("Très bon travail.\nClair et rapide.", $review->content()->text);
    }

    public function testOwnerCanChangeTheWordsOfASelectedReview(): void
    {
        $review = $this->selectedReview();

        $review->edit(['text' => 'Corrigé.', 'author' => 'Claire D.', 'authorRole' => null], 1, self::owner(), $this->later);

        self::assertSame('Corrigé.', $review->content()->text);
        self::assertNull($review->content()->authorRole);
        self::assertTrue($review->isSelected());
    }

    public function testSelectAndUnselectCheckTheVersion(): void
    {
        $review = $this->review();
        $review->pullEvents();

        try {
            $review->select(2, self::owner(), $this->later);
            self::fail('StaleVersion attendu.');
        } catch (StaleVersion) {
            self::assertFalse($review->isSelected());
        }

        // Le droit passe avant la version : l'agent reçoit toujours 403.
        try {
            $review->select(2, self::agent(), $this->later);
            self::fail('Forbidden attendu.');
        } catch (Forbidden) {
            self::assertFalse($review->isSelected());
        }

        $review->select(1, self::owner(), $this->later);
        try {
            $review->unselect(2, self::agent(), $this->later);
            self::fail('StaleVersion attendu.');
        } catch (StaleVersion) {
            self::assertTrue($review->isSelected());
        }
        self::assertCount(1, $review->pullEvents());
    }

    public function testStaleVersionIsCheckedFirst(): void
    {
        $review = $this->selectedReview();

        $this->expectException(StaleVersion::class);
        $review->edit(['text' => 'Autre.', 'rating' => 9], 2, self::agent(), $this->later);
    }

    public function testInvalidChangesAreRefused(): void
    {
        $review = $this->review();
        $review->pullEvents();

        try {
            $review->edit(['rating' => 6, 'receivedOn' => '2026-12-11'], 1, self::owner(), $this->later);
            self::fail('InvalidReview attendu.');
        } catch (InvalidReview $e) {
            self::assertSame([
                ['field' => 'rating', 'message' => 'Valeur invalide.'],
                ['field' => 'receivedOn', 'message' => 'La date ne peut pas être dans le futur.'],
            ], $e->violations);
        }
        self::assertSame(5, $review->content()->rating);
        self::assertSame([], $review->pullEvents());
    }

    public function testOnlyTheOwnerDeletes(): void
    {
        $review = $this->review();
        $review->pullEvents();

        try {
            $review->markDeleted(self::agent(), $this->later);
            self::fail('Forbidden attendu.');
        } catch (Forbidden) {
            self::assertSame([], $review->pullEvents());
        }

        $review->markDeleted(self::owner(), $this->later);
        self::assertSame([['action' => 'review.deleted', 'role' => 'owner', 'payload' => ['author' => 'Claire', 'source' => 'malt']]], $this->audit($review->pullEvents()));
    }

    public function testNotFoundMessage(): void
    {
        self::assertSame('Avis introuvable : x.', ReviewNotFound::withId('x')->getMessage());
    }
}
