<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use App\Identity\Application\InvalidCredentials;
use App\Identity\Application\Login;
use App\Identity\Infrastructure\Http\Schema\LoginRequestSchema;
use App\Identity\Infrastructure\Http\Schema\LoginResponseSchema;
use App\Shared\Infrastructure\Http\ClientIp;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class LoginController
{
    public function __construct(
        private Login $login,
        private LoginThrottle $throttle,
        private ClientIp $clientIp,
    ) {}

    #[Route('/api/auth/login', name: 'api_auth_login', methods: ['POST'])]
    #[OA\Post(operationId: 'login', summary: 'Ouvre une session (jeton porteur).', tags: ['Authentification'])]
    #[OA\Parameter(name: 'X-Client-Ip', description: 'IP du visiteur, transmise par la Server Action du front. Prise en compte pour les limites de tentatives seulement avec X-Contact-Proxy-Key valide.', in: 'header', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'X-Contact-Proxy-Key', description: 'Secret partagé (CONTACT_PROXY_SECRET) qui rend X-Client-Ip digne de confiance.', in: 'header', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: LoginRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Jeton émis.', content: new OA\JsonContent(ref: new Model(type: LoginResponseSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Identifiants invalides (invalid_credentials).', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(
        response: 429,
        description: 'Trop de tentatives (too_many_attempts).',
        headers: [new OA\Header(header: 'Retry-After', description: 'Secondes avant nouvelle tentative.', schema: new OA\Schema(type: 'integer', minimum: 1))],
        content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)),
    )]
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

        $ip = $this->clientIp->of($request);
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
