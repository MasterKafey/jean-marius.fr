<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudy;
use App\Portfolio\Domain\CaseStudyContent;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Shared\Domain\InvalidSlug;
use App\Shared\Domain\Slug;
use App\Shared\Domain\UuidV7;

final readonly class CreateCaseStudyHandler
{
    private const string PLACEHOLDER_SLUG = 'brouillon';

    public function __construct(
        private CaseStudyWrites $writes,
        private CaseStudyReferences $references,
        private CaseStudyViews $views,
    ) {}

    /**
     * Toutes les violations sont réunies avant de refuser : le client les corrige en une fois.
     *
     * @throws InvalidCaseStudy
     */
    public function __invoke(CreateCaseStudy $command): CaseStudyAdminView
    {
        $fields = $command->fields;
        $violations = [];
        $title = \is_string($fields['title'] ?? null) ? $fields['title'] : '';
        $slug = \array_key_exists('slug', $fields) ? $this->explicitSlug($fields['slug'], $violations) : $this->derivedSlug($title, $violations);
        $now = $this->writes->now();

        // Sans slug utilisable, les autres champs sont tout de même vérifiés
        // (sur un slug provisoire) : un slug refusé ne masque aucune violation.
        $content = new CaseStudyContent('', $slug ?? Slug::fromString(self::PLACEHOLDER_SLUG))->withChanges(array_diff_key($fields, ['slug' => true]));
        $violations = [...$content->violations(false, $now), ...$violations, ...$this->references->violations($fields, $content, null)];
        if ([] !== $violations || !$slug instanceof Slug) {
            throw InvalidCaseStudy::withViolations($violations);
        }

        $caseStudy = CaseStudy::create(UuidV7::generate($now), $content, $command->actor, $now);
        $this->writes->commit($caseStudy);

        return $this->views->view($caseStudy);
    }

    /**
     * Un slug fourni est pris tel quel : s'il est déjà utilisé, CaseStudyReferences le signale.
     *
     * @param list<array{field: string, message: string}> $violations
     */
    private function explicitSlug(mixed $value, array &$violations): ?Slug
    {
        try {
            return Slug::fromString(\is_string($value) ? $value : '');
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
        for ($n = 2; $this->writes->caseStudies->slugTaken($slug, null); ++$n) {
            $suffix = '-' . $n;
            $slug = Slug::fromString(rtrim(substr($base->value, 0, Slug::MAX_LENGTH - \strlen($suffix)), '-') . $suffix);
        }

        return $slug;
    }
}
