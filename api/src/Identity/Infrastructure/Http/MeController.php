<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Identity\Infrastructure\Http\Schema\CurrentUserSchema;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class MeController
{
    #[Route('/api/admin/me', name: 'api_admin_me', methods: ['GET'])]
    #[OA\Get(operationId: 'getCurrentUser', summary: 'Compte authentifié.', security: [['bearer' => []]], tags: ['Authentification'])]
    #[OA\Response(response: 200, description: 'Compte courant.', content: new OA\JsonContent(ref: new Model(type: CurrentUserSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function __invoke(#[CurrentUser] SecurityUser $user): JsonResponse
    {
        $response = new JsonResponse([
            'id' => $user->accountId,
            'email' => $user->email,
            'role' => $user->role->value,
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
