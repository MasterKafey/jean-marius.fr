<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use App\Identity\Application\RevokeToken;
use App\Identity\Infrastructure\Security\SecurityUser;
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
    public function __invoke(#[CurrentUser] SecurityUser $user): Response
    {
        ($this->revokeToken)($user->tokenId);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
