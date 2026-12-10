<?php

declare(strict_types=1);

namespace App\Availability\Infrastructure\Http;

use App\Availability\Application\GetAvailability;
use App\Availability\Infrastructure\Http\Schema\AvailabilityViewSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final readonly class GetAvailabilityController
{
    public function __construct(private GetAvailability $getAvailability) {}

    #[Route('/api/availability', name: 'api_availability_get', methods: ['GET'])]
    #[OA\Get(operationId: 'getAvailability', summary: 'Disponibilité publique.', tags: ['Disponibilité'])]
    #[OA\Response(
        response: 200,
        description: 'Disponibilité courante (Cache-Control: public, max-age=60).',
        content: new OA\JsonContent(ref: new Model(type: AvailabilityViewSchema::class)),
    )]
    public function __invoke(): JsonResponse
    {
        $response = new JsonResponse(($this->getAvailability)());
        $response->setPublic();
        $response->setMaxAge(60);

        return $response;
    }
}
