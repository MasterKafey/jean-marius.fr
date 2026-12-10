<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use App\Identity\Application\RevokeToken;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class LogoutController
{
    public function __construct(private RevokeToken $revokeToken) {}

    /**
     * Révoque le jeton qui a authentifié la requête (pare-feu "api_admin").
     */
    #[Route('/api/auth/logout', name: 'api_auth_logout', methods: ['POST'])]
    #[OA\Post(operationId: 'logout', summary: 'Révoque le jeton courant.', security: [['bearer' => []]], tags: ['Authentification'])]
    #[OA\Response(response: 204, description: 'Jeton révoqué.')]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function __invoke(#[CurrentUser] SecurityUser $user): Response
    {
        ($this->revokeToken)($user->tokenId);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
