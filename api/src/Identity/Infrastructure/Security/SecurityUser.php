<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Infrastructure\Security\ActingUser;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Utilisateur authentifié par jeton. Ne porte aucun secret : ni mot de passe,
 * ni jeton en clair, seulement l'identifiant du jeton utilisé.
 */
final readonly class SecurityUser implements UserInterface, ActingUser
{
    public function __construct(
        public string $accountId,
        public string $email,
        public ActorRole $role,
        public string $tokenId,
    ) {}

    #[\Override]
    public function actor(): Actor
    {
        return new Actor($this->accountId, $this->role);
    }

    /**
     * @return list<string>
     */
    #[\Override]
    public function getRoles(): array
    {
        return match ($this->role) {
            ActorRole::Owner => ['ROLE_OWNER'],
            ActorRole::Agent => ['ROLE_AGENT'],
        };
    }

    /**
     * @return non-empty-string
     */
    #[\Override]
    public function getUserIdentifier(): string
    {
        if ('' === $this->accountId) {
            throw new \LogicException('Identifiant de compte vide.');
        }

        return $this->accountId;
    }

    #[\Override]
    #[\Deprecated]
    public function eraseCredentials(): void {}
}
