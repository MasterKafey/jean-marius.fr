<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\PublicApi;

use App\Pages\Application\GetPublicPage;
use App\Pages\Domain\PageKey;
use App\Pages\Infrastructure\Http\PublicApi\Schema\PublicPageViewSchema;
use App\Shared\Infrastructure\Http\JsonResponses;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages fixes publiques, en lecture seule. Jamais mises en cache
 * (Cache-Control: no-store) : une étude de cas programmée apparaît à la
 * minute exacte dans les pages qui la mettent en avant. Le 404 est traduit
 * par JsonErrorListener.
 */
#[AsController]
final readonly class PublicPagesController
{
    #[Route('/api/pages/{key}', name: 'api_pages_get', methods: ['GET'])]
    #[OA\Get(
        operationId: 'getPublicPage',
        description: 'Contenu en ligne seulement, jamais la révision en attente. Les références sont résolues à l\'instant de la requête : une étude de cas mise en avant qui n\'est pas visible et un bloc d\'avis sans avis sélectionné sont omis, une référence vers une étude non visible n\'a pas de slug, un portrait dont l\'image n\'existe plus vaut null. Markdown et liens sont renvoyés tels qu\'enregistrés.',
        summary: 'Une page fixe du site.',
        tags: ['Pages publiques'],
    )]
    #[OA\Parameter(name: 'key', description: 'Clé de la page.', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: PageKey::class))]
    #[OA\Response(response: 200, description: 'La page (Cache-Control: no-store).', content: new OA\JsonContent(ref: new Model(type: PublicPageViewSchema::class, name: 'PublicPageView')))]
    #[OA\Response(response: 404, description: 'Page inconnue.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function get(string $key, GetPublicPage $getPage): JsonResponse
    {
        return JsonResponses::ok($getPage($key));
    }
}
