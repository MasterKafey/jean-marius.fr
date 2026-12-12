<?php

declare(strict_types=1);

namespace App\Tests\Integration\Blog\Console;

use App\Blog\Application\CreateArticleHandler;
use App\Blog\Application\CreateCategoryHandler;
use App\Blog\Application\EditArticleHandler;
use App\Blog\Application\PublishArticleHandler;
use App\Blog\Domain\Article;
use App\Blog\Domain\ArticleRepository;
use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryRepository;
use App\Blog\Infrastructure\Console\SeedBlogE2eCommand;
use App\Identity\Application\ActorOfEmail;
use App\Identity\Domain\AccountRepository;
use App\Shared\Domain\ActorRole;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class SeedBlogE2eCommandTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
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
        self::assertFalse($this->demoArticleExists());
        self::assertNotInstanceOf(Category::class, $this->categories()->findBySlug(SeedBlogE2eCommand::CATEGORY_SLUG));
    }

    public function testRequiresTheE2eAccountsFirst(): void
    {
        $tester = $this->tester();

        $status = $tester->execute([]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('app:e2e:seed', $tester->getDisplay());
        self::assertFalse($this->demoArticleExists());
    }

    public function testSeedsAPublishedArticleWhoseFormerSlugStillResolves(): void
    {
        $owner = $this->seedAccounts();
        $tester = $this->tester();

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $now = new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'));
        $article = $this->articles()->findVisibleBySlug(SeedBlogE2eCommand::ARTICLE_SLUG, $now);
        self::assertInstanceOf(Article::class, $article);
        self::assertSame(SeedBlogE2eCommand::ARTICLE_SLUG, $article->content()->slug->value);
        self::assertSame([SeedBlogE2eCommand::FORMER_SLUG], $article->formerSlugs());
        self::assertSame($article->id(), $this->articles()->findVisibleBySlug(SeedBlogE2eCommand::FORMER_SLUG, $now)?->id());
        self::assertEquals(new \DateTimeImmutable(SeedBlogE2eCommand::PUBLISHED_AT), $article->publishedAt());

        $category = $this->categories()->findBySlug(SeedBlogE2eCommand::CATEGORY_SLUG);
        self::assertInstanceOf(Category::class, $category);
        self::assertSame($category->id(), $article->content()->categoryId);

        // Créé, publié puis renommé par les services applicatifs : versionné et journalisé au nom de Jean.
        self::assertSame(3, $article->version());
        $actions = $this->auditActions($article->id());
        self::assertCount(3, $actions);
        foreach ($actions as $row) {
            self::assertSame($owner, $row['actor_account_id']);
            self::assertSame(ActorRole::Owner->value, $row['actor_role']);
        }
        self::assertCount(1, $this->auditActions($category->id()));
    }

    public function testSeedsANeverPublishedDraft(): void
    {
        $owner = $this->seedAccounts();
        $tester = $this->tester();

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $now = new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'));
        self::assertNotInstanceOf(Article::class, $this->articles()->findVisibleBySlug(SeedBlogE2eCommand::DRAFT_SLUG, $now));
        $row = $this->entityManager()->getConnection()->fetchAssociative(
            'SELECT id, status, published_at FROM articles WHERE slug = ?',
            [SeedBlogE2eCommand::DRAFT_SLUG],
        );
        self::assertIsArray($row);
        self::assertSame('draft', $row['status']);
        self::assertNull($row['published_at']);
        self::assertIsString($row['id']);
        $actions = $this->auditActions($row['id']);
        self::assertCount(1, $actions);
        self::assertSame($owner, $actions[0]['actor_account_id']);
    }

    public function testIsIdempotent(): void
    {
        $this->seedAccounts();
        $tester = $this->tester();

        $tester->execute([]);
        $version = $this->demoArticleVersion();
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertSame($version, $this->demoArticleVersion());
        self::assertCount(1, $this->entityManager()->getConnection()->fetchFirstColumn(
            'SELECT id FROM articles WHERE slug = ?',
            [SeedBlogE2eCommand::DRAFT_SLUG],
        ));
        self::assertCount(1, $this->entityManager()->getConnection()->fetchFirstColumn(
            'SELECT id FROM categories WHERE slug = ?',
            [SeedBlogE2eCommand::CATEGORY_SLUG],
        ));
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

        return new CommandTester(new Application($kernel)->find('app:e2e:seed-blog'));
    }

    private function command(string $environment): SeedBlogE2eCommand
    {
        $container = self::getContainer();

        return new SeedBlogE2eCommand(
            $container->get(ActorOfEmail::class),
            $container->get(CreateCategoryHandler::class),
            $container->get(CreateArticleHandler::class),
            $container->get(PublishArticleHandler::class),
            $container->get(EditArticleHandler::class),
            $this->categories(),
            $this->articles(),
            $this->entityManager(),
            $environment,
        );
    }

    private function demoArticleExists(): bool
    {
        return null !== $this->demoArticleVersion();
    }

    private function demoArticleVersion(): ?int
    {
        $version = $this->entityManager()->getConnection()->fetchOne(
            'SELECT version FROM articles WHERE slug = ?',
            [SeedBlogE2eCommand::ARTICLE_SLUG],
        );

        return is_numeric($version) ? (int) $version : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function auditActions(string $subjectId): array
    {
        return $this->entityManager()->getConnection()->fetchAllAssociative(
            'SELECT action, actor_account_id, actor_role FROM audit_entries WHERE subject_id = ? ORDER BY occurred_at, id',
            [$subjectId],
        );
    }

    private function articles(): ArticleRepository
    {
        return self::getContainer()->get(ArticleRepository::class);
    }

    private function categories(): CategoryRepository
    {
        return self::getContainer()->get(CategoryRepository::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
