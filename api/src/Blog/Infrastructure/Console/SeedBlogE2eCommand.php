<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Console;

use App\Blog\Application\CreateArticle;
use App\Blog\Application\CreateArticleHandler;
use App\Blog\Application\CreateCategory;
use App\Blog\Application\CreateCategoryHandler;
use App\Blog\Application\EditArticle;
use App\Blog\Application\EditArticleHandler;
use App\Blog\Application\PublishArticle;
use App\Blog\Application\PublishArticleHandler;
use App\Blog\Domain\ArticleRepository;
use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryRepository;
use App\Shared\Domain\Slug;
use App\Identity\Application\ActorOfEmail;
use App\Shared\Domain\Actor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Contenu de démonstration des tests de bout en bout et de Lighthouse : une
 * catégorie, un article publié dont le slug a changé (redirection 308) et un
 * brouillon, absent du site public et du sitemap.
 * Tout passe par les services applicatifs, au nom du compte e2e de Jean :
 * versionné et journalisé comme une écriture de l'API. Refuse de tourner
 * hors APP_ENV=test ; relancée, elle ne recrée rien.
 */
#[AsCommand(name: 'app:e2e:seed-blog', description: 'Crée le contenu de démonstration des tests e2e (APP_ENV=test uniquement, après app:e2e:seed).')]
final class SeedBlogE2eCommand extends Command
{
    public const string OWNER_EMAIL = 'owner@e2e.test';
    public const string CATEGORY_NAME = 'Architecture';
    public const string CATEGORY_SLUG = 'architecture';
    public const string ARTICLE_SLUG = 'article-de-demonstration';
    public const string FORMER_SLUG = 'ancien-article-de-demonstration';
    public const string DRAFT_SLUG = 'brouillon-de-demonstration';
    /** Antidaté : les articles publiés « maintenant » par les tests passent devant. */
    public const string PUBLISHED_AT = '2026-12-01T09:00:00+01:00';

    private const string BODY = <<<'MD'
        Un article publié pour les tests de bout en bout.

        ## Pourquoi un article de démonstration

        Il sert de page de référence au budget Lighthouse et à la redirection
        d'un ancien slug vers le nouveau.

        ## Un exemple de code

        ```php
        final readonly class Hello
        {
            public function __invoke(): string
            {
                return 'Bonjour';
            }
        }
        ```

        - une liste ;
        - de deux éléments.
        MD;

    public function __construct(
        private readonly ActorOfEmail $actorOfEmail,
        private readonly CreateCategoryHandler $createCategory,
        private readonly CreateArticleHandler $createArticle,
        private readonly PublishArticleHandler $publishArticle,
        private readonly EditArticleHandler $editArticle,
        private readonly CategoryRepository $categories,
        private readonly ArticleRepository $articles,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(param: 'kernel.environment')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ('test' !== $this->environment) {
            $io->error('Refusé : cette commande ne s\'exécute qu\'avec APP_ENV=test.');

            return Command::FAILURE;
        }

        $owner = ($this->actorOfEmail)(self::OWNER_EMAIL);
        if (!$owner instanceof Actor) {
            $io->error('Compte ' . self::OWNER_EMAIL . ' introuvable : lancez d\'abord app:e2e:seed.');

            return Command::FAILURE;
        }

        $this->entityManager->wrapInTransaction(function () use ($owner): void {
            $categoryId = $this->category($owner);
            if (!$this->articles->slugTaken(Slug::fromString(self::ARTICLE_SLUG), null)) {
                $this->article($owner, $categoryId);
            }
            if (!$this->articles->slugTaken(Slug::fromString(self::DRAFT_SLUG), null)) {
                $this->draft($owner, $categoryId);
            }
        });

        $io->success('Contenu e2e du blog prêt.');

        return Command::SUCCESS;
    }

    private function category(Actor $owner): string
    {
        $existing = $this->categories->findBySlug(self::CATEGORY_SLUG);
        if ($existing instanceof Category) {
            return $existing->id();
        }

        return ($this->createCategory)(new CreateCategory(self::CATEGORY_NAME, $owner))->id;
    }

    /**
     * Publié sous l'ancien slug, puis renommé : l'ancien slug reste résolu.
     */
    private function article(Actor $owner, string $categoryId): void
    {
        $created = ($this->createArticle)(new CreateArticle([
            'title' => 'Article de démonstration',
            'slug' => self::FORMER_SLUG,
            'description' => 'Un article publié pour les tests de bout en bout et le budget Lighthouse.',
            'body' => self::BODY,
            'categoryId' => $categoryId,
        ], $owner));

        $published = ($this->publishArticle)(new PublishArticle(
            $created->id,
            $created->version,
            new \DateTimeImmutable(self::PUBLISHED_AT),
            $owner,
        ));

        ($this->editArticle)(new EditArticle(
            $published->id,
            $published->version,
            ['slug' => self::ARTICLE_SLUG],
            false,
            $owner,
        ));
    }

    /**
     * Jamais publié : ni page publique, ni entrée dans le sitemap.
     */
    private function draft(Actor $owner, string $categoryId): void
    {
        ($this->createArticle)(new CreateArticle([
            'title' => 'Brouillon de démonstration',
            'slug' => self::DRAFT_SLUG,
            'description' => 'Un brouillon fictif pour les tests de bout en bout.',
            'body' => 'Un exemple de brouillon, jamais publié.',
            'categoryId' => $categoryId,
        ], $owner));
    }
}
