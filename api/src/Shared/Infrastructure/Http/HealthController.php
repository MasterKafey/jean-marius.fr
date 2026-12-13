<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Sonde de santé des images (HEALTHCHECK) et du déploiement : l'API répond et la base aussi.
 */
final readonly class HealthController
{
    public function __construct(private Connection $connection) {}

    #[Route('/api/health', name: 'api_health', methods: ['GET'])]
    #[OA\Get(operationId: 'getHealth', summary: 'Sonde de santé : API et base de données.', tags: ['Santé'])]
    #[OA\Response(
        response: 200,
        description: 'Service opérationnel.',
        content: new OA\JsonContent(
            required: ['status'],
            properties: [new OA\Property(property: 'status', type: 'string', enum: ['ok'])],
        ),
    )]
    #[OA\Response(
        response: 503,
        description: 'Base de données injoignable.',
        content: new OA\JsonContent(
            required: ['status'],
            properties: [new OA\Property(property: 'status', type: 'string', enum: ['degraded'])],
        ),
    )]
    public function __invoke(): JsonResponse
    {
        try {
            $this->connection->executeQuery('SELECT 1');
        } catch (DbalException) {
            // Aucun détail de l'exception dans la réponse : la sonde est publique.
            return new JsonResponse(['status' => 'degraded'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return new JsonResponse(['status' => 'ok']);
    }
}
