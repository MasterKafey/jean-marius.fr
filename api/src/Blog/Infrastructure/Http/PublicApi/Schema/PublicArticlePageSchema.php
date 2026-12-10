<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\PublicApi\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Blog\Application\PublicArticlePage.
 */
#[OA\Schema(description: 'Une page d\'articles visibles, du plus récent au plus ancien.', required: ['items', 'page', 'pageSize', 'total'])]
final class PublicArticlePageSchema
{
    /** @var list<PublicArticleSummarySchema> */
    #[OA\Property(description: 'Vide au-delà de la dernière page.', type: 'array', items: new OA\Items(ref: new Model(type: PublicArticleSummarySchema::class, name: 'PublicArticleSummary')))]
    public array $items;

    #[OA\Property(example: 1, minimum: 1)]
    public int $page;

    #[OA\Property(description: 'Fixe : le client ne le choisit pas.', example: 10)]
    public int $pageSize;

    #[OA\Property(description: 'Articles visibles, toutes pages confondues.', example: 12, minimum: 0)]
    public int $total;
}
