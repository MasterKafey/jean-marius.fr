<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Pages\Domain\Block\Blocks;
use App\Pages\Domain\InvalidPage;
use App\Pages\Domain\PageNotFound;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class EditPageHandler
{
    public function __construct(
        private PageWrites $writes,
        private PageReferences $references,
    ) {}

    /**
     * Le domaine décide si la modification s'applique au contenu en ligne ou
     * devient la révision en attente. Les règles hors agrégat (études de cas
     * et portrait existants, images du Markdown) portent sur les blocs
     * fournis : ce sont ceux du contenu qui en résulte, en ligne comme en
     * révision ; des blocs non fournis restent ceux déjà vérifiés. Toutes les
     * violations sont réunies avant de refuser.
     *
     * @throws PageNotFound
     * @throws StaleVersion
     * @throws InvalidPage
     */
    public function __invoke(EditPage $command): EditPageResult
    {
        $page = $this->writes->load($command->key, $command->version);
        $violations = $this->referenceViolations($command->changes);

        try {
            $outcome = $page->edit($command->changes, $command->version, $command->actor, $command->asRevision, $this->writes->now());
        } catch (InvalidPage $e) {
            throw InvalidPage::withViolations(array_values(array_unique([...$e->violations, ...$violations], \SORT_REGULAR)));
        }
        if ([] !== $violations) {
            throw InvalidPage::withViolations($violations);
        }

        // Un « sans effet » peut avoir retiré la révision : commit n'écrit que s'il y a des événements.
        $this->writes->commit($page);

        return new EditPageResult($outcome->value, PageViews::view($page));
    }

    /**
     * Un type de bloc inconnu empêche de lire les blocs : le domaine le
     * signale, sans règle de références à y ajouter.
     *
     * @param array<string, mixed> $changes
     *
     * @return list<array{field: string, message: string}>
     */
    private function referenceViolations(array $changes): array
    {
        $blocks = $changes['blocks'] ?? null;
        if (!\is_array($blocks)) {
            return [];
        }

        try {
            return $this->references->violations(Blocks::fromArray($blocks));
        } catch (InvalidPage) {
            return [];
        }
    }
}
