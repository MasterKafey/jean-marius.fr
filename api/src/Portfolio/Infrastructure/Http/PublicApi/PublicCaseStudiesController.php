<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\PublicApi;

use App\Portfolio\Application\GetPublishedCaseStudy;
use App\Portfolio\Application\ListPublishedCaseStudies;
use App\Portfolio\Infrastructure\Http\PublicApi\Schema\PublicCaseStudySummaryViewSchema;
use App\Portfolio\Infrastructure\Http\PublicApi\Schema\PublicCaseStudyViewSchema;
use App\Shared\Infrastructure\Http\JsonResponses;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Réalisations publiques, en lecture seule. Jamais mises en cache
 * (Cache-Control: no-store) : une publication programmée apparaît à la
 * minute exacte. Le 404 est traduit par JsonErrorListener.
 */
#[AsController]
final readonly class PublicCaseStudiesController
{
    #[Route('/api/case-studies', name: 'api_case_studies_list', methods: ['GET'])]
    #[OA\Get(operationId: 'listPublishedCaseStudies', description: 'Études de cas visibles à l\'instant de la requête, de la plus récente à la plus ancienne.', summary: 'Études de cas publiées.', tags: ['Réalisations publiques'])]
    #[OA\Response(response: 200, description: 'Études de cas (Cache-Control: no-store).', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: PublicCaseStudySummaryViewSchema::class, name: 'PublicCaseStudySummaryView'))))]
    public function list(ListPublishedCaseStudies $listCaseStudies): JsonResponse
    {
        return JsonResponses::ok($listCaseStudies());
    }

    #[Route('/api/case-studies/{slug}', name: 'api_case_studies_get', methods: ['GET'])]
    #[OA\Get(operationId: 'getPublishedCaseStudy', description: 'Le slug peut être un ancien slug : la réponse porte alors le slug courant, et le front redirige. Contenu en ligne seulement, jamais la révision en attente. Un slug qui ne respecte pas le motif, une étude absente ou non visible : 404.', summary: 'Une étude de cas publiée.', tags: ['Réalisations publiques'])]
    #[OA\Response(response: 200, description: 'L\'étude de cas (Cache-Control: no-store).', content: new OA\JsonContent(ref: new Model(type: PublicCaseStudyViewSchema::class, name: 'PublicCaseStudyView')))]
    #[OA\Response(response: 404, description: 'Étude de cas introuvable ou pas encore visible.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function get(string $slug, GetPublishedCaseStudy $getCaseStudy): JsonResponse
    {
        return JsonResponses::ok($getCaseStudy($slug));
    }
}
