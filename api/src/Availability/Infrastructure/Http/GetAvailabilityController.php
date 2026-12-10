<?php

declare(strict_types=1);

namespace App\Availability\Infrastructure\Http;

use App\Availability\Application\GetAvailability;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final readonly class GetAvailabilityController
{
    public function __construct(private GetAvailability $getAvailability) {}

    #[Route('/api/availability', name: 'api_availability_get', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $response = new JsonResponse(($this->getAvailability)());
        $response->setPublic();
        $response->setMaxAge(60);

        return $response;
    }
}
