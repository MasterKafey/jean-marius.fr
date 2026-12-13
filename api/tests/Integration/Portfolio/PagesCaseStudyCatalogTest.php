<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portfolio;

use App\Pages\Application\PublicCaseStudySummary;
use App\Portfolio\Domain\CaseStudy;
use App\Portfolio\Domain\CaseStudyContent;
use App\Portfolio\Domain\Figure;
use App\Portfolio\Infrastructure\Doctrine\DoctrineCaseStudyRepository;
use App\Portfolio\Infrastructure\PagesCaseStudyCatalog;
use App\Shared\Application\MediaCatalog;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Slug;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class PagesCaseStudyCatalogTest extends KernelTestCase
{
    private Actor $owner;

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $this->owner = new Actor(Uuid::v7()->toRfc4122(), ActorRole::Owner);
    }

    public function testVisibleSummaryReturnsLiveContentOfVisibleCaseStudy(): void
    {
        $caseStudy = $this->published('visible', '2026-12-02 08:00:00');
        $caseStudy->edit(['title' => 'Titre proposé', 'summary' => 'Résumé proposé'], $caseStudy->version(), new Actor(Uuid::v7()->toRfc4122(), ActorRole::Agent), false, $this->at('2026-12-03 08:00:00'));
        $this->repository()->save($caseStudy);
        $this->entityManager()->clear();

        $summary = $this->catalog()->visibleSummary($caseStudy->id(), $this->at('2026-12-10 12:00:00'));

        self::assertInstanceOf(PublicCaseStudySummary::class, $summary);
        self::assertSame('visible', $summary->slug);
        self::assertSame('ArchiLAN', $summary->title);
        self::assertSame('Un résumé.', $summary->summary);
        self::assertSame([
            ['value' => 1142, 'unit' => null, 'approximate' => true, 'label' => 'tests', 'asOf' => '2026-11-30', 'sourceUrl' => null],
        ], $summary->figures);
    }

    public function testVisibleSummaryIsNullForDraftUnpublishedScheduledAndUnknown(): void
    {
        $draft = $this->draft('brouillon');
        $unpublished = $this->published('depubliee', '2026-12-02 08:00:00');
        $unpublished->unpublish($this->owner, $this->at('2026-12-03 08:00:00'));
        $this->repository()->save($unpublished);
        $scheduled = $this->published('programmee', '2026-12-11 09:00:00');
        $this->entityManager()->clear();

        $now = $this->at('2026-12-11 08:59:59');
        foreach ([$draft->id(), $unpublished->id(), $scheduled->id(), Uuid::v7()->toRfc4122(), 'pas-un-uuid'] as $id) {
            self::assertNull($this->catalog()->visibleSummary($id, $now), $id);
        }
        self::assertInstanceOf(PublicCaseStudySummary::class, $this->catalog()->visibleSummary($scheduled->id(), $this->at('2026-12-11 09:00:00')));
    }

    public function testVisibleSummaryExposesCoverOnlyWhenCaseStudyHasOne(): void
    {
        $mediaId = $this->mediaId();
        $withCover = $this->published('avec-couverture', '2026-12-02 08:00:00', $mediaId, 'Capture de la plateforme');
        $withoutCover = $this->published('sans-couverture', '2026-12-02 08:00:00');
        $this->entityManager()->clear();
        $now = $this->at('2026-12-10 12:00:00');

        $cover = $this->catalog()->visibleSummary($withCover->id(), $now)?->cover;
        self::assertIsArray($cover);
        self::assertStringStartsWith('/media/', $cover['url']);
        self::assertSame('Capture de la plateforme', $cover['alt']);
        self::assertNull($this->catalog()->visibleSummary($withoutCover->id(), $now)?->cover);
    }

    private function mediaId(): string
    {
        $id = Uuid::v7()->toRfc4122();
        $sha256 = hash('sha256', $id);
        $this->entityManager()->getConnection()->insert('media', [
            'id' => $id,
            'sha256' => $sha256,
            'file' => substr($sha256, 0, 32) . '.png',
            'mime_type' => 'image/png',
            'width' => 1,
            'height' => 1,
            'bytes' => 1,
            'uploaded_at' => '2026-12-01 09:00:00+00',
        ]);

        return $id;
    }

    private function catalog(): PagesCaseStudyCatalog
    {
        return new PagesCaseStudyCatalog($this->repository(), self::getContainer()->get(MediaCatalog::class));
    }

    private function repository(): DoctrineCaseStudyRepository
    {
        return new DoctrineCaseStudyRepository($this->entityManager());
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function draft(string $slug, ?string $coverMediaId = null, ?string $coverAlt = null): CaseStudy
    {
        $content = new CaseStudyContent(
            title: 'ArchiLAN',
            slug: Slug::fromString($slug),
            description: 'Une description.',
            summary: 'Un résumé.',
            body: 'Du texte.',
            figures: [new Figure(1142, 'tests', '2026-11-30', approximate: true)],
            coverMediaId: $coverMediaId,
            coverAlt: $coverAlt,
        );
        $caseStudy = CaseStudy::create(Uuid::v7()->toRfc4122(), $content, $this->owner, $this->at('2026-12-01 10:00:00'));
        $this->repository()->save($caseStudy);

        return $caseStudy;
    }

    private function published(string $slug, string $publishedAt, ?string $coverMediaId = null, ?string $coverAlt = null): CaseStudy
    {
        $caseStudy = $this->draft($slug, $coverMediaId, $coverAlt);
        $caseStudy->publish($this->owner, false, $this->at($publishedAt), $this->at('2026-12-02 08:00:00'));
        $this->repository()->save($caseStudy);

        return $caseStudy;
    }

    private function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }
}
