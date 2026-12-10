<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use App\Identity\Infrastructure\Security\SecurityUser;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class MeController
{
    #[Route('/api/admin/me', name: 'api_admin_me', methods: ['GET'])]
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
