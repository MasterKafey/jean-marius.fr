<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Domain\Forbidden;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Réponses JSON pour les erreurs attendues sous /api/* : 403 (Forbidden du
 * domaine), 404 et 405. Toute autre exception, 500 compris, est laissée au
 * gestionnaire par défaut pour ne jamais masquer une panne.
 */
final class JsonErrorListener
{
    #[AsEventListener(event: 'kernel.exception')]
    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $throwable = $event->getThrowable();
        $response = match (true) {
            $throwable instanceof Forbidden => $this->error('forbidden', Response::HTTP_FORBIDDEN),
            $throwable instanceof NotFoundHttpException => $this->error('not_found', Response::HTTP_NOT_FOUND),
            $throwable instanceof MethodNotAllowedHttpException => $this->error('method_not_allowed', Response::HTTP_METHOD_NOT_ALLOWED, $throwable->getHeaders()),
            default => null,
        };

        if ($response instanceof JsonResponse) {
            $event->setResponse($response);
        }
    }

    /**
     * @param array<mixed> $headers
     */
    private function error(string $code, int $status, array $headers = []): JsonResponse
    {
        return new JsonResponse(['error' => $code], $status, $headers + ['Cache-Control' => 'no-store']);
    }
}
