<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portfolio;

use App\Pages\Application\PublicCaseStudySummary;
use App\Portfolio\Domain\CaseStudy;
use App\Portfolio\Domain\CaseStudyContent;
use App\Portfolio\Domain\Figure;
use App\Portfolio\Infrastructure\Doctrine\DoctrineCaseStudyRepository;
use App\Portfolio\Infrastructure\PagesCaseStudyCatalog;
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

    private function catalog(): PagesCaseStudyCatalog
    {
        return new PagesCaseStudyCatalog($this->repository());
    }

    private function repository(): DoctrineCaseStudyRepository
    {
        return new DoctrineCaseStudyRepository($this->entityManager());
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function draft(string $slug): CaseStudy
    {
        $content = new CaseStudyContent(
            title: 'ArchiLAN',
            slug: Slug::fromString($slug),
            description: 'Une description.',
            summary: 'Un résumé.',
            body: 'Du texte.',
            figures: [new Figure(1142, 'tests', '2026-11-30', approximate: true)],
        );
        $caseStudy = CaseStudy::create(Uuid::v7()->toRfc4122(), $content, $this->owner, $this->at('2026-12-01 10:00:00'));
        $this->repository()->save($caseStudy);

        return $caseStudy;
    }

    private function published(string $slug, string $publishedAt): CaseStudy
    {
        $caseStudy = $this->draft($slug);
        $caseStudy->publish($this->owner, false, $this->at($publishedAt), $this->at('2026-12-02 08:00:00'));
        $this->repository()->save($caseStudy);

        return $caseStudy;
    }

    private function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }
}
