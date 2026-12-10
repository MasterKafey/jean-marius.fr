<?php

declare(strict_types=1);

namespace App\Settings\Infrastructure\Http;

use App\Settings\Application\GetSettings;
use App\Settings\Infrastructure\Http\Schema\SettingsViewSchema;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final readonly class GetSettingsController
{
    public function __construct(private GetSettings $getSettings) {}

    #[Route('/api/admin/settings', name: 'api_admin_settings_get', methods: ['GET'])]
    #[OA\Get(
        operationId: 'getSettings',
        summary: 'Réglages du site.',
        security: [['bearer' => []]],
        tags: ['Réglages'],
    )]
    #[OA\Response(response: 200, description: 'Réglages courants.', content: new OA\JsonContent(ref: new Model(type: SettingsViewSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function __invoke(): JsonResponse
    {
        $response = new JsonResponse(($this->getSettings)());
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
