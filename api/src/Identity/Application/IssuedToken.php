<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\ApiToken;
use App\Shared\Domain\ActorRole;

/**
 * Résultat d'une émission de jeton. Porte le jeton en clair : à rendre une
 * seule fois à son destinataire, jamais à persister ni à journaliser.
 */
final readonly class IssuedToken
{
    public function __construct(
        public string $id,
        #[\SensitiveParameter]
        public string $token,
        public ?\DateTimeImmutable $expiresAt,
        public ActorRole $role,
    ) {}

    public static function of(ApiToken $token, #[\SensitiveParameter] string $plain, ActorRole $role): self
    {
        return new self($token->id(), $plain, $token->expiresAt(), $role);
    }
}
