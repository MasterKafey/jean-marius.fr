<?php

declare(strict_types=1);

namespace App\Tests\Integration\Pages;

use App\Pages\Domain\Page;
use App\Pages\Domain\PageContent;
use App\Pages\Domain\PageKey;
use App\Pages\Domain\PageRepository;
use App\Pages\Infrastructure\Doctrine\DoctrinePageRepository;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Revision\EditOutcome;
use App\Shared\Domain\Revision\PendingRevision;
use App\Shared\Domain\Revision\StaleVersion;
use App\Tests\Unit\Pages\PageFixtures;
use Doctrine\Common\EventManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class PageRepositoryTest extends KernelTestCase
{
    use PageFixtures;

    private Actor $owner;
    private Actor $agent;

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $this->owner = new Actor(Uuid::v7()->toRfc4122(), ActorRole::Owner);
        $this->agent = new Actor(Uuid::v7()->toRfc4122(), ActorRole::Agent);
    }

    public function testMigrationCreatesTheSixPages(): void
    {
        $rows = $this->connection()->fetchAllAssociative('SELECT key, content, pending_revision, version FROM pages ORDER BY key COLLATE "C"');

        self::assertSame(['a-propos', 'accueil', 'contact', 'mentions-legales', 'offre', 'realisations'], array_column($rows, 'key'));
        foreach ($rows as $row) {
            self::assertIsString($row['key']);
            self::assertIsString($row['content']);
            // jsonb ne garde pas l'ordre des clés : mêmes clés, mêmes valeurs.
            $stored = json_decode($row['content'], true, 512, \JSON_THROW_ON_ERROR);
            self::assertIsArray($stored);
            ksort($stored);
            $expected = new PageContent()->toArray();
            ksort($expected);
            self::assertSame($expected, $stored, $row['key']);
            self::assertNull($row['pending_revision']);
            self::assertSame(1, $row['version']);
        }

        $pages = $this->pages()->all();
        self::assertSame(PageKey::cases(), array_map(static fn(Page $page): PageKey => $page->key(), $pages));
        foreach ($pages as $page) {
            self::assertTrue(new PageContent()->equals($page->content()));
            self::assertNull($page->pendingRevision());
            self::assertSame(1, $page->version());
        }
    }

    public function testPageRoundTripKeepsBlocksOrderAndPendingRevision(): void
    {
        $page = $this->pages()->get(PageKey::Offre);
        $blocks = self::fullBlocks();
        self::assertSame(EditOutcome::Applied, $page->edit(['seoTitle' => 'Offre', 'description' => 'Une offre.', 'blocks' => $blocks], 1, $this->owner, false, $this->time('2026-12-11 09:00:00')));
        $proposed = [$blocks[0], self::richText(20, 'Proposé'), ...\array_slice($blocks, 1)];
        self::assertSame(EditOutcome::RevisionSaved, $page->edit(['blocks' => $proposed], 1, $this->agent, false, $this->time('2026-12-11 09:30:00.123456')));
        $this->pages()->save($page);
        $this->entityManager()->clear();

        $reloaded = $this->pages()->get(PageKey::Offre);

        self::assertNotSame($page, $reloaded);
        self::assertSame(PageKey::Offre, $reloaded->key());
        self::assertSame(2, $reloaded->version());
        self::assertSame(['seoTitle' => 'Offre', 'description' => 'Une offre.', 'blocks' => $blocks], $reloaded->content()->toArray());
        // Colonne à la seconde, comme pour les articles ; la date de la révision garde ses microsecondes.
        self::assertEquals($this->time('2026-12-11 09:30:00'), $reloaded->updatedAt());

        $revision = $reloaded->pendingRevision();
        self::assertInstanceOf(PendingRevision::class, $revision);
        self::assertSame($proposed, $revision->content->toArray()['blocks']);
        self::assertSame($this->agent->accountId, $revision->authorId);
        self::assertSame(ActorRole::Agent, $revision->authorRole);
        self::assertEquals($this->time('2026-12-11 09:30:00.123456'), $revision->createdAt);

        // Rien n'a changé : la version reste la même.
        $this->pages()->save($reloaded);
        self::assertSame(2, $this->storedVersion(PageKey::Offre));
    }

    public function testRejectingARevisionClearsItAndBumpsTheVersion(): void
    {
        $page = $this->pages()->get(PageKey::Accueil);
        $page->edit(['description' => 'Proposée.'], 1, $this->agent, false, $this->time('2026-12-11 09:00:00'));
        $this->pages()->save($page);

        $page->rejectRevision(2, $this->owner, $this->time('2026-12-11 10:00:00'));
        $this->pages()->save($page);
        $this->entityManager()->clear();

        self::assertNull($this->pages()->get(PageKey::Accueil)->pendingRevision());
        self::assertSame(3, $this->storedVersion(PageKey::Accueil));
        self::assertNull($this->connection()->fetchOne('SELECT pending_revision FROM pages WHERE key = ?', ['accueil']));
    }

    public function testConcurrentPageSaveThrowsStaleVersion(): void
    {
        $first = $this->pages();
        $second = $this->secondRepository();

        $mine = $first->get(PageKey::APropos);
        $theirs = $second->get(PageKey::APropos);
        $theirs->edit(['description' => 'Leur description.'], 1, $this->agent, false, $this->time('2026-12-11 09:00:00'));
        $second->save($theirs);
        $mine->edit(['description' => 'Ma description.'], 1, $this->owner, false, $this->time('2026-12-11 09:01:00'));

        try {
            $first->save($mine);
            self::fail('StaleVersion attendue.');
        } catch (StaleVersion $exception) {
            self::assertSame('Le contenu a été modifié entre-temps. Rechargez la page.', $exception->getMessage());
        }
        self::assertSame(2, $this->storedVersion(PageKey::APropos));
        self::assertSame('', $this->connection()->fetchOne("SELECT content ->> 'description' FROM pages WHERE key = ?", ['a-propos']));
    }

    public function testPagesUsingCaseStudyFindsLiveAndPendingReferences(): void
    {
        $highlighted = Uuid::v7()->toRfc4122();
        $cited = Uuid::v7()->toRfc4122();
        $proposed = Uuid::v7()->toRfc4122();
        $unused = Uuid::v7()->toRfc4122();

        $accueil = $this->pages()->get(PageKey::Accueil);
        $accueil->edit(['blocks' => [self::with(self::fullBlock('case_study_highlight'), ['caseStudyId'], $highlighted)]], 1, $this->owner, false, $this->time('2026-12-11 09:00:00'));
        $this->pages()->save($accueil);

        $references = self::with(self::fullBlock('references'), ['items'], [
            ['period' => null, 'title' => 'Sans étude', 'text' => 'Un texte.', 'caseStudyId' => null],
            ['period' => '2025', 'title' => 'Mission', 'text' => 'Un texte.', 'caseStudyId' => $cited],
        ]);
        $realisations = $this->pages()->get(PageKey::Realisations);
        $realisations->edit(['blocks' => [$references]], 1, $this->owner, false, $this->time('2026-12-11 09:00:00'));
        $this->pages()->save($realisations);

        $offre = $this->pages()->get(PageKey::Offre);
        $offre->edit(['blocks' => [self::with(self::fullBlock('case_study_highlight'), ['caseStudyId'], $proposed), $references]], 1, $this->agent, false, $this->time('2026-12-11 09:00:00'));
        $this->pages()->save($offre);

        self::assertSame([PageKey::Accueil], $this->pages()->pagesUsingCaseStudy($highlighted));
        self::assertSame([PageKey::Offre, PageKey::Realisations], $this->pages()->pagesUsingCaseStudy($cited));
        self::assertSame([PageKey::Offre], $this->pages()->pagesUsingCaseStudy($proposed));
        self::assertSame([], $this->pages()->pagesUsingCaseStudy($unused));
        self::assertSame([], $this->pages()->pagesUsingCaseStudy('Un texte.'));
    }

    public function testUnreadableContentNamesTheTableAndThePage(): void
    {
        $this->connection()->executeStatement('UPDATE pages SET content = ? WHERE key = ?', ['{"blocks": [{"type": "inconnu"}]}', 'offre']);

        try {
            $this->pages()->get(PageKey::Offre);
            self::fail('Document illisible accepté.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('pages', $exception->getMessage());
            self::assertStringContainsString('offre', $exception->getMessage());
        }

        $this->entityManager()->clear();
        try {
            $this->pages()->all();
            self::fail('Document illisible accepté.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('pages', $exception->getMessage());
            self::assertStringContainsString('offre', $exception->getMessage());
        }
    }

    public function testUnreadablePendingRevisionNamesTheTableAndThePage(): void
    {
        $this->connection()->executeStatement('UPDATE pages SET pending_revision = ? WHERE key = ?', ['{"content": {}, "authorId": "x", "authorRole": "inconnu", "createdAt": "2026-12-11"}', 'a-propos']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/pages.*a-propos/');

        $this->pages()->get(PageKey::APropos);
    }

    private function pages(): PageRepository
    {
        return new DoctrinePageRepository($this->entityManager());
    }

    /**
     * Second EntityManager sur la même connexion : il a sa propre unité de
     * travail, comme une seconde requête HTTP concurrente.
     */
    private function secondRepository(): PageRepository
    {
        $entityManager = $this->entityManager();
        $events = $entityManager->getEventManager();
        self::assertInstanceOf(EventManager::class, $events);

        return new DoctrinePageRepository(new EntityManager($entityManager->getConnection(), $entityManager->getConfiguration(), $events));
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function connection(): \Doctrine\DBAL\Connection
    {
        return $this->entityManager()->getConnection();
    }

    private function storedVersion(PageKey $key): int
    {
        $version = $this->connection()->fetchOne('SELECT version FROM pages WHERE key = ?', [$key->value]);
        self::assertIsInt($version);

        return $version;
    }

    private function time(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }
}
