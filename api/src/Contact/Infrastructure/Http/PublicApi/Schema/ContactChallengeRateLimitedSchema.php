<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\PublicApi\Schema;

use App\Contact\Infrastructure\Http\PublicApi\ContactController;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Trop de défis demandés depuis cette IP cliente dans l\'heure.', required: ['error', 'message'])]
final class ContactChallengeRateLimitedSchema
{
    #[OA\Property(description: 'Code d\'erreur stable.', example: 'too_many_challenges', enum: ['too_many_challenges'])]
    public string $error;

    #[OA\Property(description: 'Message à montrer tel quel au visiteur.', example: ContactController::TOO_MANY_CHALLENGES)]
    public string $message;
}
