<?php

declare(strict_types=1);

namespace App\Settings\Infrastructure\Http;

use App\Settings\Application\ChangeSettings;
use App\Settings\Application\ChangeSettingsHandler;
use App\Settings\Application\SettingsView;
use App\Settings\Infrastructure\Http\Schema\ChangeSettingsRequestSchema;
use App\Settings\Infrastructure\Http\Schema\SettingsViewSchema;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use App\Shared\Infrastructure\Http\Schema\ViolationsSchema;
use App\Shared\Infrastructure\Security\CurrentActor;
use Doctrine\ORM\EntityManagerInterface;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ChangeSettingsController
{
    public function __construct(
        private ChangeSettingsHandler $handler,
        private CurrentActor $currentActor,
        private EntityManagerInterface $entityManager,
    ) {}

    #[Route('/api/admin/settings', name: 'api_admin_settings_change', methods: ['PUT'])]
    #[OA\Put(
        operationId: 'changeSettings',
        summary: 'Modifie les réglages du site (compte de Jean uniquement).',
        security: [['bearer' => []]],
        tags: ['Réglages'],
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(ref: new Model(type: ChangeSettingsRequestSchema::class)),
    )]
    #[OA\Response(response: 200, description: 'Réglages enregistrés.', content: new OA\JsonContent(ref: new Model(type: SettingsViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Données invalides. Champ possible : agentCanPublish.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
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

        $value = $payload['agentCanPublish'] ?? null;
        if (!\is_bool($value) || 1 !== \count($payload)) {
            return $this->noStore(new JsonResponse(
                ['violations' => [['field' => 'agentCanPublish', 'message' => 'Valeur invalide.']]],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            ));
        }

        $command = new ChangeSettings($value, $this->currentActor->get());

        // Réglage et ligne d'audit (écouteur synchrone) : une seule transaction.
        // Forbidden est traduite en 403 par JsonErrorListener.
        $view = $this->entityManager->wrapInTransaction(fn(): SettingsView => ($this->handler)($command));

        return $this->noStore(new JsonResponse($view));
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
