<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Doctrine;

use App\Pages\Domain\Page;
use App\Pages\Domain\PageKey;
use App\Pages\Domain\PageNotFound;
use App\Pages\Domain\PageRepository;
use App\Shared\Domain\Revision\StaleVersion;
use App\Shared\Infrastructure\Doctrine\UnreadableJsonDocument;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;

/**
 * Contenu et révision en attente sont deux colonnes jsonb mappées : save()
 * flushe, et la colonne version (verrou optimiste) monte à chaque
 * enregistrement qui change la page, révision seule comprise.
 */
final readonly class DoctrinePageRepository implements PageRepository
{
    private const string TABLE = 'pages';

    public function __construct(private EntityManagerInterface $entityManager) {}

    /**
     * @throws UnreadableJsonDocument contenu ou révision illisible en base
     */
    #[\Override]
    public function get(PageKey $key): Page
    {
        try {
            $page = $this->entityManager->find(Page::class, $key);
        } catch (UnreadableJsonDocument $e) {
            throw $e->inRow(self::TABLE, $key->value);
        }

        return $page ?? throw PageNotFound::withKey($key);
    }

    /**
     * Dans l'ordre de PageKey (celui de la navigation).
     *
     * @throws UnreadableJsonDocument
     */
    #[\Override]
    public function all(): array
    {
        try {
            $pages = $this->entityManager->getRepository(Page::class)->findAll();
        } catch (UnreadableJsonDocument $e) {
            throw $this->located($e);
        }

        $byKey = [];
        foreach ($pages as $page) {
            $byKey[$page->key()->value] = $page;
        }

        return array_values(array_filter(array_map(static fn(PageKey $key): ?Page => $byKey[$key->value] ?? null, PageKey::cases())));
    }

    /**
     * @throws StaleVersion la page a changé en base depuis son chargement
     */
    #[\Override]
    public function save(Page $page): void
    {
        try {
            $this->entityManager->persist($page);
            $this->entityManager->flush();
        } catch (OptimisticLockException) {
            throw StaleVersion::create();
        }
    }

    /**
     * Tout champ caseStudyId, à n'importe quelle profondeur des blocs, du
     * contenu en ligne ou de la révision : aujourd'hui case_study_highlight
     * et references.items[], demain tout bloc qui reprendra ce nom de champ.
     */
    #[\Override]
    public function pagesUsingCaseStudy(string $caseStudyId): array
    {
        $keys = $this->entityManager->getConnection()->fetchFirstColumn(
            <<<'SQL'
                SELECT key FROM pages
                WHERE jsonb_path_exists(content, 'lax $.blocks.**.caseStudyId ? (@ == $id)', jsonb_build_object('id', CAST(:id AS text)))
                   OR jsonb_path_exists(pending_revision, 'lax $.content.blocks.**.caseStudyId ? (@ == $id)', jsonb_build_object('id', CAST(:id AS text)))
                SQL,
            ['id' => $caseStudyId],
        );

        return array_values(array_filter(PageKey::cases(), static fn(PageKey $key): bool => \in_array($key->value, $keys, true)));
    }

    private function located(UnreadableJsonDocument $error): UnreadableJsonDocument
    {
        return UnreadableJsonDocument::locate(
            $this->entityManager->getConnection(),
            self::TABLE,
            'key',
            ['content' => PageContentType::NAME, 'pending_revision' => PagePendingRevisionType::NAME],
            $error,
        );
    }
}
