<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Domain\Conflict;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\NotFound;
use App\Shared\Domain\ValidationFailed;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Réponses JSON pour les erreurs attendues sous /api/* :
 * - 400 invalid_request : corps JSON illisible (InvalidJsonBody) ;
 * - 403 forbidden : Forbidden du domaine ;
 * - 404 not_found : route inconnue ou NotFound du domaine ;
 * - 405 method_not_allowed ;
 * - 409 conflict : Conflict du domaine (version périmée), ou un code plus
 *   précis avec son message (revision_pending : une révision attend déjà) ;
 * - 422 {"violations": [...]} : ValidationFailed du domaine.
 *
 * Les bases du domaine vivent dans Shared : aucun module n'est connu ici.
 * Toute autre exception, 500 compris, est laissée au gestionnaire par défaut
 * pour ne jamais masquer une panne.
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
            $throwable instanceof InvalidJsonBody => JsonResponses::error('invalid_request', Response::HTTP_BAD_REQUEST),
            $throwable instanceof Forbidden => JsonResponses::error('forbidden', Response::HTTP_FORBIDDEN),
            $throwable instanceof NotFound, $throwable instanceof NotFoundHttpException => JsonResponses::error('not_found', Response::HTTP_NOT_FOUND),
            $throwable instanceof MethodNotAllowedHttpException => JsonResponses::error('method_not_allowed', Response::HTTP_METHOD_NOT_ALLOWED, $throwable->getHeaders()),
            $throwable instanceof Conflict => $this->conflict($throwable),
            $throwable instanceof ValidationFailed => JsonResponses::violations($throwable->violations),
            default => null,
        };

        if ($response instanceof JsonResponse) {
            $event->setResponse($response);
        }
    }

    /**
     * Le conflit générique garde son corps historique ; un conflit précis
     * porte aussi son message, lisible tel quel par l'agent.
     */
    private function conflict(Conflict $conflict): JsonResponse
    {
        $code = $conflict->errorCode();
        if ('conflict' === $code) {
            return JsonResponses::error($code, Response::HTTP_CONFLICT);
        }

        return JsonResponses::error($code, Response::HTTP_CONFLICT, message: $conflict->getMessage());
    }
}
