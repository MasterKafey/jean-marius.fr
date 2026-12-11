<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portfolio;

use App\Portfolio\Domain\CaseStudy;
use App\Portfolio\Domain\CaseStudyContent;
use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\CaseStudyRepository;
use App\Portfolio\Domain\Figure;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Portfolio\Infrastructure\Doctrine\DoctrineCaseStudyRepository;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Link;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Shared\Domain\Revision\PendingRevision;
use App\Shared\Domain\Revision\StaleVersion;
use App\Shared\Domain\Slug;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class CaseStudyRepositoryTest extends KernelTestCase
{
    private Actor $owner;
    private Actor $agent;

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $this->owner = new Actor(Uuid::v7()->toRfc4122(), ActorRole::Owner);
        $this->agent = new Actor(Uuid::v7()->toRfc4122(), ActorRole::Agent);
    }

    public function testCaseStudyRoundTrip(): void
    {
        $caseStudy = $this->published('archilan');
        $live = $caseStudy->content();
        $caseStudy->edit(['title' => 'Titre proposé', 'slug' => 'titre-propose', 'stack' => ['PHP'], 'figures' => []], $caseStudy->version(), $this->agent, false, $this->at('2026-12-03 09:30:00.123456'));
        $this->caseStudies()->save($caseStudy);
        $this->entityManager()->clear();

        $reloaded = $this->caseStudies()->get($caseStudy->id());

        self::assertNotSame($caseStudy, $reloaded);
        self::assertSame(PublicationStatus::Published, $reloaded->status());
        self::assertEquals($this->at('2026-12-02 08:00:00'), $reloaded->publishedAt());
        self::assertEquals($this->at('2026-12-01 10:00:00'), $reloaded->createdAt());
        self::assertEquals($this->at('2026-12-03 09:30:00'), $reloaded->updatedAt());
        self::assertSame($caseStudy->version(), $reloaded->version());
        self::assertSame($live->toArray(), $reloaded->content()->toArray());
        self::assertSame(86.84, $reloaded->content()->figures[1]->value);
        self::assertSame(1142, $reloaded->content()->figures[0]->value);
        self::assertSame([], $reloaded->formerSlugs());

        $revision = $reloaded->pendingRevision();
        self::assertInstanceOf(PendingRevision::class, $revision);
        self::assertSame('Titre proposé', $revision->content->title);
        self::assertSame('titre-propose', $revision->content->slug->value);
        self::assertSame(['PHP'], $revision->content->stack);
        self::assertSame([], $revision->content->figures);
        self::assertSame($live->links[0]->toArray(), $revision->content->links[0]->toArray());
        self::assertSame($this->agent->accountId, $revision->authorId);
        self::assertSame(ActorRole::Agent, $revision->authorRole);
        self::assertEquals($this->at('2026-12-03 09:30:00.123456'), $revision->createdAt);

        // Rien n'a changé : la version reste la même.
        $this->caseStudies()->save($reloaded);
        self::assertSame($caseStudy->version(), $this->storedVersion($caseStudy));
    }

    public function testGetUnknownOrMalformedIdThrowsCaseStudyNotFound(): void
    {
        foreach ([Uuid::v7()->toRfc4122(), 'pas-un-uuid'] as $id) {
            try {
                $this->caseStudies()->get($id);
                self::fail('CaseStudyNotFound attendue.');
            } catch (CaseStudyNotFound) {
            }
        }
        self::assertNull($this->caseStudies()->findVisibleById('pas-un-uuid', $this->at('2026-12-10 12:00:00')));
    }

    public function testSlugColumnFollowsTheLiveContent(): void
    {
        $caseStudy = $this->published('ancien-slug');
        self::assertSame('ancien-slug', $this->storedSlug($caseStudy));

        $caseStudy->edit(['slug' => 'nouveau-slug'], $caseStudy->version(), $this->agent, false, $this->at('2026-12-03 09:00:00'));
        $this->caseStudies()->save($caseStudy);
        self::assertSame('ancien-slug', $this->storedSlug($caseStudy));

        $caseStudy->approveRevision($caseStudy->version(), $this->owner, $this->at('2026-12-03 10:00:00'));
        $this->caseStudies()->save($caseStudy);
        $this->entityManager()->clear();

        self::assertSame('nouveau-slug', $this->storedSlug($caseStudy));
        $reloaded = $this->caseStudies()->get($caseStudy->id());
        self::assertSame('nouveau-slug', $reloaded->content()->slug->value);
        self::assertSame(['ancien-slug'], $reloaded->formerSlugs());
        self::assertNull($reloaded->pendingRevision());
    }

    public function testConcurrentSaveWithOldVersionThrowsStaleVersion(): void
    {
        $id = $this->draft('brouillon')->id();
        $this->entityManager()->clear();
        $first = $this->caseStudies();
        $second = $this->secondRepository();

        $mine = $first->get($id);
        $theirs = $second->get($id);
        $theirs->edit(['title' => 'Leur titre'], 1, $this->agent, false, $this->at('2026-12-03 09:00:00'));
        $second->save($theirs);
        $mine->edit(['title' => 'Mon titre'], 1, $this->owner, false, $this->at('2026-12-03 09:01:00'));

        try {
            $first->save($mine);
            self::fail('StaleVersion attendue.');
        } catch (StaleVersion) {
        }
        self::assertSame('Leur titre', $this->connection()->fetchOne("SELECT content ->> 'title' FROM case_studies WHERE id = ?", [$id]));
    }

    public function testFindVisibleExcludesScheduledAndDrafts(): void
    {
        $older = $this->published('plus-ancienne', '2026-11-20 08:00:00');
        $visible = $this->published('visible', '2026-12-02 08:00:00');
        $this->published('programmee', '2026-12-20 08:00:00');
        $this->draft('brouillon');
        $inReview = $this->draft('en-relecture');
        $inReview->submitForReview($this->owner, $this->at('2026-12-02 09:00:00'));
        $this->caseStudies()->save($inReview);
        $unpublished = $this->published('depubliee');
        $unpublished->unpublish($this->owner, $this->at('2026-12-03 09:00:00'));
        $this->caseStudies()->save($unpublished);
        $now = $this->at('2026-12-10 12:00:00');

        self::assertSame([$visible->id(), $older->id()], $this->ids($this->caseStudies()->findVisible($now)));
        self::assertCount(3, $this->caseStudies()->findVisible($this->at('2026-12-20 08:00:00')));
        self::assertSame($visible->id(), $this->caseStudies()->findVisibleById($visible->id(), $now)?->id());
        self::assertNull($this->caseStudies()->findVisibleById($inReview->id(), $now));
        self::assertNull($this->caseStudies()->findVisibleById(Uuid::v7()->toRfc4122(), $now));
    }

    public function testFindVisibleBySlugResolvesFormerSlug(): void
    {
        $caseStudy = $this->published('ancien-slug');
        $caseStudy->edit(['slug' => 'nouveau-slug'], $caseStudy->version(), $this->owner, false, $this->at('2026-12-03 09:00:00'));
        $this->caseStudies()->save($caseStudy);
        $caseStudy->edit(['slug' => 'slug-propose'], $caseStudy->version(), $this->agent, false, $this->at('2026-12-03 10:00:00'));
        $this->caseStudies()->save($caseStudy);
        $this->draft('brouillon');
        $this->entityManager()->clear();
        $now = $this->at('2026-12-10 12:00:00');

        self::assertSame($caseStudy->id(), $this->caseStudies()->findVisibleBySlug('nouveau-slug', $now)?->id());
        self::assertSame($caseStudy->id(), $this->caseStudies()->findVisibleBySlug('ancien-slug', $now)?->id());
        self::assertNull($this->caseStudies()->findVisibleBySlug('slug-propose', $now));
        self::assertNull($this->caseStudies()->findVisibleBySlug('brouillon', $now));
        self::assertNull($this->caseStudies()->findVisibleBySlug('inconnu', $now));
        self::assertNull($this->caseStudies()->findVisibleBySlug('ancien-slug', $this->at('2026-12-01 12:00:00')));
    }

    public function testSlugTakenIncludesPendingAndFormer(): void
    {
        $caseStudy = $this->published('ancien-slug');
        $caseStudy->edit(['slug' => 'slug-en-ligne'], $caseStudy->version(), $this->owner, false, $this->at('2026-12-03 09:00:00'));
        $this->caseStudies()->save($caseStudy);
        $caseStudy->edit(['slug' => 'slug-propose'], $caseStudy->version(), $this->agent, false, $this->at('2026-12-03 10:00:00'));
        $this->caseStudies()->save($caseStudy);
        $other = Uuid::v7()->toRfc4122();

        foreach (['slug-en-ligne', 'ancien-slug', 'slug-propose'] as $slug) {
            self::assertTrue($this->caseStudies()->slugTaken(Slug::fromString($slug), null), $slug);
            self::assertTrue($this->caseStudies()->slugTaken(Slug::fromString($slug), $other), $slug);
            self::assertTrue($this->caseStudies()->slugTaken(Slug::fromString($slug), 'pas-un-uuid'), $slug);
            self::assertFalse($this->caseStudies()->slugTaken(Slug::fromString($slug), $caseStudy->id()), $slug);
        }
        self::assertFalse($this->caseStudies()->slugTaken(Slug::fromString('libre'), null));
    }

    public function testDuplicateLiveSlugIsReportedAsSlugAlreadyUsed(): void
    {
        $this->draft('doublon');
        $caseStudy = CaseStudy::create(Uuid::v7()->toRfc4122(), $this->content('doublon'), $this->owner, $this->at('2026-12-01 10:00:00'));

        try {
            $this->caseStudies()->save($caseStudy);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $exception) {
            self::assertSame([['field' => 'slug', 'message' => 'Ce slug est déjà utilisé.']], $exception->violations);
        }
    }

    public function testRemoveDeletesOnlyTheLoadedVersion(): void
    {
        $removed = $this->draft('supprimee');
        $this->caseStudies()->remove($removed);
        self::assertFalse($this->entityManager()->contains($removed));
        self::assertFalse($this->connection()->fetchOne('SELECT 1 FROM case_studies WHERE id = ?', [$removed->id()]));
        self::assertFalse($this->caseStudies()->slugTaken(Slug::fromString('supprimee'), null));

        $stale = $this->draft('perimee');
        $this->connection()->executeStatement('UPDATE case_studies SET version = version + 1 WHERE id = ?', [$stale->id()]);
        try {
            $this->caseStudies()->remove($stale);
            self::fail('Suppression d\'une étude de cas modifiée entre-temps acceptée.');
        } catch (StaleVersion) {
        }
        self::assertSame(2, $this->storedVersion($stale));
    }

    public function testFindForAdminFiltersByStatusNewestFirst(): void
    {
        $first = $this->draft('premiere');
        $second = $this->published('deuxieme');
        $third = $this->draft('troisieme');

        self::assertSame([$third->id(), $second->id(), $first->id()], $this->ids($this->caseStudies()->findForAdmin(null)));
        self::assertSame([$third->id(), $first->id()], $this->ids($this->caseStudies()->findForAdmin(PublicationStatus::Draft)));
        self::assertSame([$second->id()], $this->ids($this->caseStudies()->findForAdmin(PublicationStatus::Published)));
        self::assertSame([], $this->caseStudies()->findForAdmin(PublicationStatus::Unpublished));
    }

    public function testUnreadableDocumentNamesTheTableAndTheCaseStudy(): void
    {
        $caseStudy = $this->published('illisible');
        $this->entityManager()->clear();
        $this->connection()->executeStatement("UPDATE case_studies SET content = jsonb_set(content, '{slug}', '\"Pas Un Slug\"') WHERE id = ?", [$caseStudy->id()]);

        foreach ([
            fn(): mixed => $this->caseStudies()->get($caseStudy->id()),
            fn(): mixed => $this->caseStudies()->findVisible($this->at('2026-12-10 12:00:00')),
            fn(): mixed => $this->caseStudies()->findForAdmin(null),
        ] as $load) {
            $this->entityManager()->clear();
            try {
                $load();
                self::fail('Document illisible accepté.');
            } catch (\RuntimeException $exception) {
                self::assertStringContainsString('case_studies', $exception->getMessage());
                self::assertStringContainsString($caseStudy->id(), $exception->getMessage());
            }
        }
    }

    public function testUnreadableFormerSlugsNameTheTableAndTheCaseStudy(): void
    {
        $caseStudy = $this->draft('anciens-slugs');
        $this->entityManager()->clear();
        $this->connection()->executeStatement("UPDATE case_studies SET former_slugs = '{\"a\": 1}' WHERE id = ?", [$caseStudy->id()]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/case_studies.*' . $caseStudy->id() . '/');

        $this->caseStudies()->get($caseStudy->id());
    }

    private function caseStudies(): CaseStudyRepository
    {
        return new DoctrineCaseStudyRepository($this->entityManager());
    }

    /**
     * Second EntityManager sur la même connexion : il a sa propre unité de
     * travail, comme une seconde requête HTTP concurrente.
     */
    private function secondRepository(): CaseStudyRepository
    {
        $entityManager = $this->entityManager();
        $events = $entityManager->getEventManager();
        self::assertInstanceOf(EventManager::class, $events);

        return new DoctrineCaseStudyRepository(new EntityManager($entityManager->getConnection(), $entityManager->getConfiguration(), $events));
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function connection(): Connection
    {
        return $this->entityManager()->getConnection();
    }

    private function content(string $slug): CaseStudyContent
    {
        return new CaseStudyContent(
            title: 'ArchiLAN',
            slug: Slug::fromString($slug),
            seoTitle: 'Titre SEO',
            description: 'Une description.',
            client: 'ArchiLAN',
            period: '2024 – 2026',
            role: 'Architecte',
            summary: 'Un résumé.',
            body: "# Corps\n\nDu texte.",
            stack: ['Symfony', 'Next.js'],
            figures: [
                new Figure(1142, 'tests', '2026-11-30', approximate: true),
                new Figure(86.84, 'couverture', '2026-11-30', '%', sourceUrl: 'https://archilan.fr/qualite'),
            ],
            coverMediaId: Uuid::v7()->toRfc4122(),
            coverAlt: 'Une image',
            links: [Link::fromArray(['label' => 'Le site', 'href' => 'https://archilan.fr'])],
        );
    }

    private function draft(string $slug): CaseStudy
    {
        $caseStudy = CaseStudy::create(Uuid::v7()->toRfc4122(), $this->content($slug), $this->owner, $this->at('2026-12-01 10:00:00'));
        $this->caseStudies()->save($caseStudy);

        return $caseStudy;
    }

    private function published(string $slug, string $publishedAt = '2026-12-02 08:00:00'): CaseStudy
    {
        $caseStudy = $this->draft($slug);
        $caseStudy->publish($this->owner, false, $this->at($publishedAt), $this->at('2026-12-02 08:00:00'));
        $this->caseStudies()->save($caseStudy);

        return $caseStudy;
    }

    private function storedVersion(CaseStudy $caseStudy): int
    {
        $version = $this->connection()->fetchOne('SELECT version FROM case_studies WHERE id = ?', [$caseStudy->id()]);
        self::assertIsInt($version);

        return $version;
    }

    private function storedSlug(CaseStudy $caseStudy): mixed
    {
        return $this->connection()->fetchOne('SELECT slug FROM case_studies WHERE id = ?', [$caseStudy->id()]);
    }

    /**
     * @param list<CaseStudy> $caseStudies
     *
     * @return list<string>
     */
    private function ids(array $caseStudies): array
    {
        return array_map(static fn(CaseStudy $caseStudy): string => $caseStudy->id(), $caseStudies);
    }

    private function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }
}
