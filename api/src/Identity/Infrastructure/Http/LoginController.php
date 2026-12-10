<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use App\Identity\Application\InvalidCredentials;
use App\Identity\Application\Login;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class LoginController
{
    public function __construct(
        private Login $login,
        private LoginThrottle $throttle,
    ) {}

    #[Route('/api/auth/login', name: 'api_auth_login', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $payload = json_decode($request->getContent(), true, 3, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->error('invalid_request', Response::HTTP_BAD_REQUEST);
        }
        $email = \is_array($payload) ? ($payload['email'] ?? null) : null;
        $password = \is_array($payload) ? ($payload['password'] ?? null) : null;
        if (!\is_string($email) || !\is_string($password)) {
            return $this->error('invalid_request', Response::HTTP_BAD_REQUEST);
        }

        $ip = $request->getClientIp();
        $limit = $this->throttle->consume($ip, $email);
        if (!$limit->isAccepted()) {
            $response = $this->error('too_many_attempts', Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));

            return $response;
        }

        try {
            $issued = ($this->login)($email, $password);
        } catch (InvalidCredentials) {
            return $this->error('invalid_credentials', Response::HTTP_UNAUTHORIZED);
        }
        $this->throttle->reset($ip, $email);

        return $this->noStore(new JsonResponse([
            'token' => $issued->token,
            'expiresAt' => $issued->expiresAt?->format(\DATE_ATOM),
            'role' => $issued->role->value,
        ]));
    }

    private function error(string $code, int $status): JsonResponse
    {
        return $this->noStore(new JsonResponse(['error' => $code], $status));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
