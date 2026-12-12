<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Contact\Application\ContactMessageView.
 */
#[OA\Schema(description: 'Message de contact vu par Jean. Les textes sont bruts : à afficher comme du texte, jamais comme du HTML.', required: ['id', 'name', 'email', 'subject', 'message', 'status', 'receivedAt'])]
final class ContactMessageViewSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(example: 'Claire Martin', maxLength: 100)]
    public string $name;

    #[OA\Property(format: 'email', example: 'claire@example.com', maxLength: 180)]
    public string $email;

    #[OA\Property(example: 'Un projet', maxLength: 150)]
    public string $subject;

    #[OA\Property(description: 'Fins de ligne LF.', maxLength: 5000)]
    public string $message;

    #[OA\Property(description: 'Non lu, Lu, Traité ou Indésirable.', enum: ['non_lu', 'lu', 'traite', 'indesirable'])]
    public string $status;

    #[OA\Property(description: 'Réception (ISO 8601, heure de Paris).', format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $receivedAt;
}
