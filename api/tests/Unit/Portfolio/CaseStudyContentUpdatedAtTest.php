<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portfolio;

use App\Portfolio\Domain\CaseStudy;
use App\Portfolio\Domain\CaseStudyContent;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Slug;
use PHPUnit\Framework\TestCase;

/**
 * contentUpdatedAt ne bouge que si ce que le public voit change.
 */
final class CaseStudyContentUpdatedAtTest extends TestCase
{
    private \DateTimeImmutable $t0;
    private Actor $owner;
    private Actor $agent;

    protected function setUp(): void
    {
        $this->t0 = new \DateTimeImmutable('2026-12-10 15:00:00', new \DateTimeZone('Europe/Paris'));
        $this->owner = new Actor('owner-1', ActorRole::Owner);
        $this->agent = new Actor('agent-1', ActorRole::Agent);
    }

    private function at(int $hours): \DateTimeImmutable
    {
        return $this->t0->modify(\sprintf('+%d hours', $hours));
    }

    private function draft(): CaseStudy
    {
        return CaseStudy::create('cs-1', new CaseStudyContent('Mon titre', Slug::fromString('mon-titre'), description: 'Une description', summary: 'Un résumé', body: 'Un corps'), $this->agent, $this->t0);
    }

    private function published(): CaseStudy
    {
        $caseStudy = $this->draft();
        $caseStudy->publish($this->owner, false, null, $this->at(1));

        return $caseStudy;
    }

    public function testStartsAtCreation(): void
    {
        self::assertEquals($this->t0, $this->draft()->contentUpdatedAt());
    }

    public function testDraftEditsAndReviewTransitionsDoNotMoveIt(): void
    {
        $caseStudy = $this->draft();

        $caseStudy->edit(['title' => 'Autre titre'], 1, $this->owner, false, $this->at(1));
        $caseStudy->submitForReview($this->agent, $this->at(2));
        $caseStudy->backToDraft($this->owner, $this->at(3));

        self::assertEquals($this->t0, $caseStudy->contentUpdatedAt());
        self::assertEquals($this->at(3), $caseStudy->updatedAt());
    }

    public function testPublishMovesIt(): void
    {
        self::assertEquals($this->at(1), $this->published()->contentUpdatedAt());
    }

    public function testProposedAndRejectedRevisionsDoNotMoveIt(): void
    {
        $caseStudy = $this->published();

        $caseStudy->edit(['title' => 'Titre révisé'], 1, $this->agent, false, $this->at(2));
        self::assertEquals($this->at(1), $caseStudy->contentUpdatedAt());

        $caseStudy->rejectRevision(1, $this->owner, $this->at(3));
        self::assertEquals($this->at(1), $caseStudy->contentUpdatedAt());
        self::assertEquals($this->at(3), $caseStudy->updatedAt());
    }

    public function testApprovingARevisionMovesIt(): void
    {
        $caseStudy = $this->published();
        $caseStudy->edit(['title' => 'Titre révisé', 'slug' => 'titre-revise'], 1, $this->agent, false, $this->at(2));

        $caseStudy->approveRevision(1, $this->owner, $this->at(3));

        self::assertEquals($this->at(3), $caseStudy->contentUpdatedAt());
    }

    public function testDirectEditOfPublishedContentMovesIt(): void
    {
        $caseStudy = $this->published();

        $caseStudy->edit(['slug' => 'nouveau-slug'], 1, $this->owner, false, $this->at(4));

        self::assertEquals($this->at(4), $caseStudy->contentUpdatedAt());
    }

    public function testUnpublishMovesItAndEditingAnUnpublishedCaseStudyDoesNot(): void
    {
        $caseStudy = $this->published();

        $caseStudy->unpublish($this->owner, $this->at(5));
        self::assertEquals($this->at(5), $caseStudy->contentUpdatedAt());

        $caseStudy->edit(['title' => 'Hors ligne'], 1, $this->owner, false, $this->at(6));
        self::assertEquals($this->at(5), $caseStudy->contentUpdatedAt());
    }
}
