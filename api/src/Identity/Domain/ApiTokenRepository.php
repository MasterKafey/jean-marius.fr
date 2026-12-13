<?php

declare(strict_types=1);

namespace App\Identity\Domain;

interface ApiTokenRepository
{
    /**
     * Recherche par empreinte SHA-256 (voir ApiToken::hashOf) : le jeton en
     * clair n'est jamais stocké ni comparé.
     */
    public function ofHash(string $tokenHash): ?ApiToken;

    public function ofId(string $id): ?ApiToken;

    public function save(ApiToken $token): void;

    /**
     * Supprime les jetons expirés à cet instant (date d'expiration passée ou
     * atteinte, voir ApiToken::isUsable). Les jetons sans expiration restent.
     *
     * @return int nombre de jetons supprimés
     */
    public function deleteExpired(\DateTimeImmutable $now): int;
}
