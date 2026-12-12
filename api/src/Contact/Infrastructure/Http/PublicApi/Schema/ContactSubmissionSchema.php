<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\PublicApi\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Message d\'un visiteur. Les champs sont validés après le champ piège, le jeton et la limite de débit.', required: ['name', 'email', 'subject', 'message', 'token'])]
final class ContactSubmissionSchema
{
    #[OA\Property(example: 'Claire Martin', maxLength: 100)]
    public string $name;

    #[OA\Property(example: 'claire@example.com', maxLength: 180)]
    public string $email;

    #[OA\Property(example: 'Un projet de refonte', maxLength: 150)]
    public string $subject;

    #[OA\Property(example: "Bonjour,\nj'ai un projet.", maxLength: 5000)]
    public string $message;

    #[OA\Property(description: 'Champ piège, caché aux humains : rempli, l\'envoi est ignoré sans le dire (202).', example: '')]
    public string $website;

    #[OA\Property(description: 'Jeton de GET /api/contact/form-token. Absent, invalide, de moins de 3 secondes ou de plus de 2 heures : l\'envoi est ignoré sans le dire (202).', example: '1797076800.UNhY4JhezH9gQYqvDMWrWH9CwlcKiECVqejMrND2VFw')]
    public string $token;

    #[OA\Property(description: 'Solution du défi de GET /api/contact/challenge, telle que l\'envoie le widget ALTCHA : base64 du JSON {algorithm, challenge, number, salt, signature}. Absente, invalide, expirée ou déjà utilisée : le message est enregistré comme indésirable, sans e-mail, avec la même réponse 202 (y compris au-delà de 1024 caractères).', type: 'string', example: 'eyJhbGdvcml0aG0iOiJTSEEtMjU2IiwiY2hhbGxlbmdlIjoiLi4uIiwibnVtYmVyIjo0Miwic2FsdCI6Ii4uLiIsInNpZ25hdHVyZSI6Ii4uLiJ9', nullable: true)]
    public ?string $altcha = null;
}
