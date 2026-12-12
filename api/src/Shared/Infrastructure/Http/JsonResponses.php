<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réponses JSON de l'API : jamais mises en cache (Cache-Control: no-store),
 * erreurs au format {"error": code} et violations au format {"violations": [...]}.
 */
final class JsonResponses
{
    private function __construct() {}

    public static function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    public static function ok(mixed $data, int $status = Response::HTTP_OK): JsonResponse
    {
        return self::noStore(new JsonResponse($data, $status));
    }

    public static function noContent(): Response
    {
        $response = new Response(null, Response::HTTP_NO_CONTENT);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * @param list<array{field: string, message: string}> $violations
     */
    public static function violations(array $violations): JsonResponse
    {
        return self::noStore(new JsonResponse(['violations' => $violations], Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /**
     * @param array<mixed> $headers
     */
    public static function error(string $code, int $status, array $headers = [], ?string $message = null): JsonResponse
    {
        $body = null === $message ? ['error' => $code] : ['error' => $code, 'message' => $message];

        return self::noStore(new JsonResponse($body, $status, $headers));
    }
}
