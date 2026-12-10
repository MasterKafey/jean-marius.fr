<?php

declare(strict_types=1);

namespace App\Availability\Infrastructure\Http;

use App\Availability\Application\AvailabilityView;
use App\Availability\Application\ChangeAvailability;
use App\Availability\Application\ChangeAvailabilityHandler;
use App\Availability\Domain\AvailabilityStatus;
use App\Availability\Domain\InvalidAvailability;
use App\Identity\Infrastructure\Security\CurrentActor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ChangeAvailabilityController
{
    public function __construct(
        private ChangeAvailabilityHandler $handler,
        private CurrentActor $currentActor,
        private EntityManagerInterface $entityManager,
    ) {}

    #[Route('/api/admin/availability', name: 'api_admin_availability_change', methods: ['PUT'])]
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $payload = json_decode($request->getContent(), true, 3, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->invalidRequest();
        }
        if (!\is_array($payload)) {
            return $this->invalidRequest();
        }

        $violations = [];
        $status = \is_string($payload['status'] ?? null) ? AvailabilityStatus::tryFrom($payload['status']) : null;
        if (!$status instanceof AvailabilityStatus) {
            $violations[] = ['field' => 'status', 'message' => 'Statut inconnu.'];
        }
        $availableFrom = $payload['availableFrom'] ?? null;
        if (null !== $availableFrom && !$this->isIsoDate($availableFrom)) {
            $violations[] = ['field' => 'availableFrom', 'message' => 'Date invalide (format AAAA-MM-JJ).'];
        }
        $message = $payload['message'] ?? null;
        if (null !== $message && !\is_string($message)) {
            $violations[] = ['field' => 'message', 'message' => 'Message invalide.'];
        }
        $availableFrom = \is_string($availableFrom) ? $availableFrom : null;
        $message = \is_string($message) ? $message : null;
        if (null === $status || [] !== $violations) {
            return $this->violations($violations);
        }

        $command = new ChangeAvailability($status, $availableFrom, $message, $this->currentActor->get());

        try {
            // Disponibilité et ligne d'audit (écouteur synchrone) : une seule transaction.
            // HandlerFailedException est laissée volontairement au gestionnaire d'erreurs par défaut (500 + rollback).
            $view = $this->entityManager->wrapInTransaction(fn(): AvailabilityView => ($this->handler)($command));
        } catch (InvalidAvailability $e) {
            return $this->violations([['field' => $e->field(), 'message' => $e->getMessage()]]);
        }

        return $this->noStore(new JsonResponse($view));
    }

    private function isIsoDate(mixed $value): bool
    {
        if (!\is_string($value)) {
            return false;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $value;
    }

    /**
     * @param list<array{field: string, message: string}> $violations
     */
    private function violations(array $violations): JsonResponse
    {
        return $this->noStore(new JsonResponse(['violations' => $violations], Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    private function invalidRequest(): JsonResponse
    {
        return $this->noStore(new JsonResponse(['error' => 'invalid_request'], Response::HTTP_BAD_REQUEST));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
