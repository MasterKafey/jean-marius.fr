<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Domain\Actor;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Auteur de la requête courante, pour les contrôleurs de l'administration de
 * tous les modules.
 */
final readonly class CurrentActor
{
    public function __construct(private Security $security) {}

    public function get(): Actor
    {
        $user = $this->security->getUser();
        if (!$user instanceof ActingUser) {
            throw new \LogicException('Aucun utilisateur authentifié par jeton : la route doit être protégée par le pare-feu "api_admin".');
        }

        return $user->actor();
    }
}
