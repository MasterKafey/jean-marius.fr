<?php

declare(strict_types=1);

namespace App\Tests\Integration\Reviews;

use App\Pages\Application\PublicReview;
use App\Reviews\Domain\Review;
use App\Reviews\Domain\ReviewContent;
use App\Reviews\Domain\ReviewNotFound;
use App\Reviews\Domain\ReviewRepository;
use App\Reviews\Infrastructure\Doctrine\DoctrineReviewRepository;
use App\Reviews\Infrastructure\PagesSelectedReviews;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Revision\StaleVersion;
use App\Shared\Domain\UuidV7;
use Doctrine\Common\EventManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class ReviewRepositoryTest extends KernelTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function reviews(?EntityManagerInterface $entityManager = null): ReviewRepository
    {
        return new DoctrineReviewRepository($entityManager ?? $this->entityManager());
    }

    private function owner(): Actor
    {
        return new Actor(Uuid::v7()->toRfc4122(), ActorRole::Owner);
    }

    private function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function newReview(string $author, ?string $receivedOn, string $createdAt = '2026-12-01 09:00:00', array $data = []): Review
    {
        $at = $this->at($createdAt);
        $content = ReviewContent::fromArray($data + ['text' => 'Avis de ' . $author, 'author' => $author, 'source' => 'malt', 'sourceUrl' => 'https://www.malt.fr/profile/x', 'receivedOn' => $receivedOn], $at);
        $review = Review::create(UuidV7::generate($at), $content, $this->owner(), $at);
        $this->reviews()->save($review);

        return $review;
    }

    /**
     * @param list<Review> $reviews
     *
     * @return list<string>
     */
    private function authors(array $reviews): array
    {
        return array_map(static fn(Review $review): string => $review->content()->author, $reviews);
    }

    public function testRoundTripWithTypedColumns(): void
    {
        $review = $this->newReview('Claire', '2026-11-02', data: [
            'authorRole' => 'CTO',
            'source' => 'linkedin',
            'sourceUrl' => 'https://linkedin.com/in/claire',
            'rating' => 5,
        ]);
        $review->select(1, $this->owner(), $this->at('2026-12-02 10:00:00'));
        $this->reviews()->save($review);
        $this->entityManager()->clear();

        $reloaded = $this->reviews()->get($review->id());

        self::assertSame([
            'text' => 'Avis de Claire',
            'author' => 'Claire',
            'authorRole' => 'CTO',
            'source' => 'linkedin',
            'sourceUrl' => 'https://linkedin.com/in/claire',
            'rating' => 5,
            'receivedOn' => '2026-11-02',
        ], $reloaded->content()->toArray());
        self::assertTrue($reloaded->isSelected());
        self::assertSame(2, $reloaded->version());
        self::assertEquals($this->at('2026-12-01 09:00:00'), $reloaded->createdAt());
        self::assertEquals($this->at('2026-12-02 10:00:00'), $reloaded->updatedAt());
        $receivedOn = $reloaded->content()->receivedOn;
        self::assertInstanceOf(\DateTimeImmutable::class, $receivedOn);
        self::assertSame('2026-11-02 00:00:00 Europe/Paris', $receivedOn->format('Y-m-d H:i:s e'));
    }

    public function testGetUnknownOrMalformedIdThrowsNotFound(): void
    {
        foreach ([Uuid::v7()->toRfc4122(), 'pas-un-uuid'] as $id) {
            try {
                $this->reviews()->get($id);
                self::fail('ReviewNotFound attendu.');
            } catch (ReviewNotFound $e) {
                self::assertSame(\sprintf('Avis introuvable : %s.', $id), $e->getMessage());
            }
        }
    }

    public function testOrderIsReceivedOnDescNullsLastThenCreatedAtDesc(): void
    {
        $this->newReview('Sans date ancien', null, '2026-12-01 08:00:00');
        $this->newReview('Ancien', '2026-01-10');
        $this->newReview('Sans date récent', null, '2026-12-02 08:00:00');
        $this->newReview('Récent', '2026-11-30');
        $this->newReview('Même jour, créé avant', '2026-06-01', '2026-12-01 08:00:00');
        $this->newReview('Même jour, créé après', '2026-06-01', '2026-12-01 10:00:00');

        self::assertSame(
            ['Récent', 'Même jour, créé après', 'Même jour, créé avant', 'Ancien', 'Sans date récent', 'Sans date ancien'],
            $this->authors($this->reviews()->all()),
        );
    }

    public function testSelectedKeepsTheSameOrderAndTheLimit(): void
    {
        foreach (['Ancien' => '2025-01-01', 'Non retenu' => '2026-11-01', 'Récent' => '2026-10-01', 'Moyen' => '2026-03-01', 'Sans date' => null] as $author => $receivedOn) {
            $review = $this->newReview($author, $receivedOn);
            if ('Non retenu' !== $author) {
                $review->select(1, $this->owner(), $this->at('2026-12-02 09:00:00'));
                $this->reviews()->save($review);
            }
        }

        self::assertSame(['Récent', 'Moyen', 'Ancien', 'Sans date'], $this->authors($this->reviews()->selected(10)));
        self::assertSame(['Récent', 'Moyen'], $this->authors($this->reviews()->selected(2)));
        self::assertSame([], $this->reviews()->selected(0));
    }

    public function testRemove(): void
    {
        $review = $this->newReview('Claire', null);

        $this->reviews()->remove($review);
        $this->entityManager()->clear();

        $this->expectException(ReviewNotFound::class);
        $this->reviews()->get($review->id());
    }

    public function testConcurrentSaveWithOldVersionThrowsStaleVersion(): void
    {
        $id = $this->newReview('Claire', null)->id();
        $this->entityManager()->clear();
        $entityManager = $this->entityManager();
        $events = $entityManager->getEventManager();
        self::assertInstanceOf(EventManager::class, $events);
        $second = $this->reviews(new EntityManager($entityManager->getConnection(), $entityManager->getConfiguration(), $events));

        $mine = $this->reviews()->get($id);
        $theirs = $second->get($id);
        $theirs->edit(['author' => 'Leur nom'], 1, $this->owner(), $this->at('2026-12-03 09:00:00'));
        $second->save($theirs);
        $mine->edit(['author' => 'Mon nom'], 1, $this->owner(), $this->at('2026-12-03 09:01:00'));

        try {
            $this->reviews()->save($mine);
            self::fail('StaleVersion attendue.');
        } catch (StaleVersion) {
            self::assertSame('Leur nom', $entityManager->getConnection()->fetchOne('SELECT author FROM reviews WHERE id = ?', [$id]));
        }
    }

    public function testPagesPortReturnsSelectedReviewsAsPublicReviews(): void
    {
        $review = $this->newReview('Claire', '2026-11-02', data: ['authorRole' => 'CTO', 'sourceUrl' => 'https://malt.fr/x', 'rating' => 4]);
        $review->select(1, $this->owner(), $this->at('2026-12-02 09:00:00'));
        $this->reviews()->save($review);
        $this->newReview('Non retenu', '2026-11-03');

        $port = new PagesSelectedReviews($this->reviews());

        self::assertEquals(
            [new PublicReview('Avis de Claire', 'Claire', 'CTO', 'malt', 'https://malt.fr/x', 4)],
            $port->selected(6),
        );
    }
}
