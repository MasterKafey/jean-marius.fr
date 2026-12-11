<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\Article;
use App\Blog\Domain\ArticleContent;
use App\Blog\Domain\ArticleRepository;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\InvalidSlug;
use App\Shared\Domain\Slug;
use App\Shared\Domain\UuidV7;

final readonly class CreateArticleHandler
{
    private const string PLACEHOLDER_SLUG = 'brouillon';

    public function __construct(
        private ArticleRepository $articles,
        private ArticleWrites $writes,
        private ContentReferences $references,
        private ArticleViews $views,
    ) {}

    /**
     * Toutes les violations sont réunies avant de refuser : le client les corrige en une fois.
     *
     * @throws InvalidArticle
     */
    public function __invoke(CreateArticle $command): ArticleAdminView
    {
        $fields = $command->fields;
        $violations = $this->references->violations($fields, null);

        $slug = \array_key_exists('slug', $fields) ? $this->explicitSlug((string) $fields['slug'], $violations) : $this->derivedSlug($fields['title'] ?? '', $violations);

        // Sans slug utilisable, les autres champs sont tout de même vérifiés
        // (sur un slug provisoire) : un slug refusé ne masque aucune violation.
        $content = new ArticleContent(
            title: $fields['title'] ?? '',
            slug: $slug ?? Slug::fromString(self::PLACEHOLDER_SLUG),
            seoTitle: $fields['seoTitle'] ?? null,
            description: $fields['description'] ?? '',
            body: $fields['body'] ?? '',
            categoryId: $fields['categoryId'] ?? null,
            coverMediaId: $fields['coverMediaId'] ?? null,
            coverAlt: $fields['coverAlt'] ?? null,
        );
        $violations = [...$content->violations(false), ...$violations];
        if ([] !== $violations || !$slug instanceof Slug) {
            throw InvalidArticle::withViolations($violations);
        }

        $now = $this->writes->now();
        $article = Article::create(UuidV7::generate($now), $content, $command->actor, $now);
        $this->writes->commit($article);

        return $this->views->view($article);
    }

    /**
     * Un slug fourni est pris tel quel : s'il est déjà utilisé, ContentReferences le signale.
     *
     * @param list<array{field: string, message: string}> $violations
     */
    private function explicitSlug(string $value, array &$violations): ?Slug
    {
        try {
            return Slug::fromString($value);
        } catch (InvalidSlug $e) {
            array_push($violations, ...$e->violations);

            return null;
        }
    }

    /**
     * Déduit du titre ; s'il est pris, on essaie -2, -3… en raccourcissant
     * la base pour rester dans la longueur maximale.
     *
     * @param list<array{field: string, message: string}> $violations
     */
    private function derivedSlug(string $title, array &$violations): ?Slug
    {
        if ('' === trim($title)) {
            // Le contenu signale « Le titre est obligatoire. ».
            return null;
        }
        try {
            $base = Slug::fromTitle($title);
        } catch (InvalidSlug $e) {
            array_push($violations, ...$e->violations);

            return null;
        }

        $slug = $base;
        for ($n = 2; $this->articles->slugTaken($slug, null); ++$n) {
            $suffix = '-' . $n;
            $slug = Slug::fromString(rtrim(substr($base->value, 0, Slug::MAX_LENGTH - \strlen($suffix)), '-') . $suffix);
        }

        return $slug;
    }
}
