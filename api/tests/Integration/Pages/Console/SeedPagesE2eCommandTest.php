<?php

declare(strict_types=1);

namespace App\Tests\Integration\Pages\Console;

use App\Identity\Application\ActorOfEmail;
use App\Identity\Domain\AccountRepository;
use App\Pages\Application\EditPageHandler;
use App\Pages\Application\GetPage;
use App\Pages\Application\PageAdminView;
use App\Pages\Infrastructure\Console\SeedPagesE2eCommand;
use App\Portfolio\Application\CaseStudyAdminSummary;
use App\Portfolio\Application\CaseStudyContentView;
use App\Portfolio\Application\CreateCaseStudyHandler;
use App\Portfolio\Application\GetCaseStudy;
use App\Portfolio\Application\ListCaseStudies;
use App\Portfolio\Application\PublishCaseStudyHandler;
use App\Reviews\Application\ChangeReviewSelectionHandler;
use App\Reviews\Application\CreateReviewHandler;
use App\Reviews\Application\ListReviews;
use App\Reviews\Application\ReviewView;
use App\Shared\Domain\ActorRole;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class SeedPagesE2eCommandTest extends KernelTestCase
{
    private const array PAGES = ['accueil', 'offre', 'a-propos', 'realisations'];

    protected function setUp(): void
    {
        self::bootKernel();
        // Les chiffres de la maquette sont datés du 11 décembre 2026 : le
        // passage e2e a lieu après, l'horloge figée des tests est avant.
        $clock = self::getContainer()->get(MockClock::class);
        self::assertInstanceOf(MockClock::class, $clock);
        $clock->modify('2026-12-12 10:00:00');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonTestEnvironments(): iterable
    {
        yield 'dev' => ['dev'];
        yield 'prod' => ['prod'];
        yield 'empty' => [''];
        yield 'near miss' => ['testing'];
    }

    #[DataProvider('nonTestEnvironments')]
    public function testRefusesToRunOutsideTheTestEnvironment(string $environment): void
    {
        $this->seedAccounts();
        $tester = new CommandTester($this->command($environment));

        $status = $tester->execute([]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('APP_ENV=test', $tester->getDisplay());
        self::assertSame([], $this->page('accueil')->content->blocks);
        self::assertSame([], $this->caseStudies());
        self::assertSame([], $this->reviews());
    }

    public function testRequiresTheE2eAccountsFirst(): void
    {
        $tester = $this->tester();

        $status = $tester->execute([]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('app:e2e:seed', $tester->getDisplay());
        self::assertSame([], $this->page('accueil')->content->blocks);
    }

    public function testSeedsTheHomeOfTheMockupWithAPublishedHighlightedCaseStudy(): void
    {
        $owner = $this->seedAccounts();
        $tester = $this->tester();

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $caseStudies = $this->caseStudies();
        self::assertCount(1, $caseStudies);
        $caseStudy = $caseStudies[0];
        self::assertSame(SeedPagesE2eCommand::CASE_STUDY_SLUG, $caseStudy->slug);
        self::assertSame('published', $caseStudy->status);

        $blocks = $this->page('accueil')->content->blocks;
        self::assertSame(
            ['hero', 'steps', 'key_figures', 'case_study_highlight', 'steps', 'references', 'reviews', 'cta'],
            array_column($blocks, 'type'),
        );
        self::assertSame([
            SeedPagesE2eCommand::HOME_HERO,
            SeedPagesE2eCommand::HOME_MESSAGE,
            SeedPagesE2eCommand::HOME_FIGURES,
            SeedPagesE2eCommand::HOME_PROOF,
            SeedPagesE2eCommand::HOME_HOW,
            SeedPagesE2eCommand::HOME_REFERENCES,
            SeedPagesE2eCommand::HOME_REVIEWS,
            SeedPagesE2eCommand::HOME_CTA,
        ], array_column($blocks, 'id'));
        self::assertSame(['label' => 'Parlons de votre équipe', 'href' => 'mailto:jean.marius@dyosis.com'], $blocks[0]['primaryCta']);
        self::assertSame(['label' => 'Voir la preuve', 'href' => '#' . SeedPagesE2eCommand::HOME_PROOF], $blocks[0]['secondaryCta']);
        self::assertSame('Plus de code, sans perdre la main sur la prod', $blocks[1]['title']);
        $figures = $blocks[2]['items'];
        self::assertIsArray($figures);
        self::assertCount(4, $figures);
        self::assertContains(true, array_column($figures, 'approximate'));
        self::assertContains('%', array_column($figures, 'unit'));
        self::assertIsString($blocks[2]['footnote']);
        self::assertSame($caseStudy->id, $blocks[3]['caseStudyId']);
        $checklist = $blocks[3]['checklist'];
        self::assertIsArray($checklist);
        self::assertIsArray($checklist['items']);
        self::assertCount(4, $checklist['items']);
        self::assertSame('Comment on travaille', $blocks[4]['title']);
        // Signature : la bio reste courte et ne répète pas le nom affiché à côté.
        self::assertIsString($blocks[0]['bio']);
        self::assertLessThanOrEqual(60, mb_strlen($blocks[0]['bio']));
        self::assertStringNotContainsString('Jean Marius', $blocks[0]['bio']);

        // Réalisations : six chiffres aux unités de huit caractères (cas le plus large à 360 px).
        $portfolio = $this->page('realisations')->content->blocks;
        self::assertSame(['rich_text', 'key_figures'], array_column($portfolio, 'type'));
        self::assertSame(SeedPagesE2eCommand::PORTFOLIO_FIGURES, $portfolio[1]['id']);
        $portfolioFigures = $portfolio[1]['items'];
        self::assertIsArray($portfolioFigures);
        self::assertCount(6, $portfolioFigures);
        foreach (array_column($portfolioFigures, 'unit') as $unit) {
            self::assertIsString($unit);
            self::assertSame(8, mb_strlen($unit), $unit);
        }

        foreach (self::PAGES as $key) {
            self::assertNotSame([], $this->page($key)->content->blocks, $key);
            // Écrit par les services applicatifs : journalisé au nom de Jean.
            $actors = $this->entityManager()->getConnection()->fetchAllAssociative(
                "SELECT actor_account_id, actor_role FROM audit_entries WHERE subject_id = ? AND action = 'page.edited'",
                [$key],
            );
            self::assertSame([['actor_account_id' => $owner, 'actor_role' => ActorRole::Owner->value]], $actors, $key);
        }
    }

    public function testSeedsTwoVerifiableReviewsOnlyOneOfThemDisplayed(): void
    {
        $this->seedAccounts();

        $this->tester()->execute([]);

        $reviews = $this->reviews();
        self::assertCount(2, $reviews);
        $byUrl = array_column(
            array_map(static fn(ReviewView $review): array => ['url' => $review->content['sourceUrl'], 'selected' => $review->selected], $reviews),
            'selected',
            'url',
        );
        self::assertSame([
            SeedPagesE2eCommand::DISPLAYED_REVIEW_URL => true,
            SeedPagesE2eCommand::HIDDEN_REVIEW_URL => false,
        ], $byUrl);
    }

    public function testSeedsNoForbiddenWordNorPrice(): void
    {
        $this->seedAccounts();

        $this->tester()->execute([]);

        $caseStudies = $this->caseStudies();
        self::assertNotEmpty($caseStudies);
        $getCaseStudy = self::getContainer()->get(GetCaseStudy::class);
        $seeded = json_encode([
            array_map(fn(string $key): array => (array) $this->page($key)->content, self::PAGES),
            array_map(static fn(ReviewView $review): array => $review->content, $this->reviews()),
            array_map(static fn(CaseStudyAdminSummary $study): CaseStudyContentView => $getCaseStudy($study->id)->content, $caseStudies),
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        foreach (['symfony', 'développeur php', 'full stack', 'fullstack', "ans d'expérience", '€', 'tarif', 'tjm'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, mb_strtolower($seeded), $forbidden);
        }
    }

    public function testIsIdempotent(): void
    {
        $this->seedAccounts();
        $tester = $this->tester();

        $tester->execute([]);
        $versions = array_map(fn(string $key): int => $this->page($key)->version, self::PAGES);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertSame($versions, array_map(fn(string $key): int => $this->page($key)->version, self::PAGES));
        self::assertCount(1, $this->caseStudies());
        self::assertCount(2, $this->reviews());
    }

    /**
     * @return string identifiant du compte de Jean
     */
    private function seedAccounts(): string
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        new CommandTester(new Application($kernel)->find('app:e2e:seed'))->execute([]);
        $owner = self::getContainer()->get(AccountRepository::class)->ofEmail('owner@e2e.test');
        self::assertNotNull($owner);

        return $owner->id();
    }

    private function tester(): CommandTester
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        return new CommandTester(new Application($kernel)->find('app:e2e:seed-pages'));
    }

    private function command(string $environment): SeedPagesE2eCommand
    {
        $container = self::getContainer();

        return new SeedPagesE2eCommand(
            $container->get(ActorOfEmail::class),
            $container->get(CreateCaseStudyHandler::class),
            $container->get(PublishCaseStudyHandler::class),
            $container->get(ListCaseStudies::class),
            $container->get(CreateReviewHandler::class),
            $container->get(ChangeReviewSelectionHandler::class),
            $container->get(ListReviews::class),
            $container->get(GetPage::class),
            $container->get(EditPageHandler::class),
            $this->entityManager(),
            $environment,
        );
    }

    private function page(string $key): PageAdminView
    {
        return self::getContainer()->get(GetPage::class)($key);
    }

    /**
     * @return list<CaseStudyAdminSummary>
     */
    private function caseStudies(): array
    {
        return self::getContainer()->get(ListCaseStudies::class)(null);
    }

    /**
     * @return list<ReviewView>
     */
    private function reviews(): array
    {
        return self::getContainer()->get(ListReviews::class)();
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
