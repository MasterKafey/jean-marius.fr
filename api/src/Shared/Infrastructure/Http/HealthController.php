<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController
{
    #[Route('/api/health', name: 'api_health', methods: ['GET'])]
    #[OA\Get(operationId: 'getHealth', summary: 'Sonde de santé.', tags: ['Santé'])]
    #[OA\Response(
        response: 200,
        description: 'Service opérationnel.',
        content: new OA\JsonContent(
            required: ['status'],
            properties: [new OA\Property(property: 'status', type: 'string', enum: ['ok'])],
        ),
    )]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok']);
    }
}
