<?php

declare(strict_types=1);

namespace App\Reviews\Domain;

/**
 * Plateforme où l'avis a été laissé : seulement des sources vérifiables,
 * où le lien mène à l'avis d'origine (décision de Jean, 11/12/2026).
 */
enum ReviewSource: string
{
    case Malt = 'malt';
    case Codeur = 'codeur';
    case Linkedin = 'linkedin';

    public function label(): string
    {
        return match ($this) {
            self::Malt => 'Malt',
            self::Codeur => 'Codeur',
            self::Linkedin => 'LinkedIn',
        };
    }

    /**
     * Vrai si l'hôte de $url (adresse https:// déjà valide) est un domaine de
     * la plateforme ou l'un de ses sous-domaines, sans tenir compte de la
     * casse. Un nom qui se contente de finir pareil (evilmalt.fr) ou qui
     * contient le domaine plus haut (malt.fr.evil.com) est refusé.
     */
    public function isHostOf(string $url): bool
    {
        // Sans hôte lisible : chaîne vide, qui ne correspond à aucun domaine.
        // Les domaines sont en ASCII : strtolower suffit pour comparer.
        $host = strtolower((string) parse_url($url, \PHP_URL_HOST));

        return array_any($this->domains(), fn(string $domain): bool => $host === $domain || str_ends_with($host, '.' . $domain));
    }

    /**
     * @return list<string>
     */
    private function domains(): array
    {
        return match ($this) {
            self::Malt => ['malt.fr', 'malt.com'],
            self::Codeur => ['codeur.com'],
            self::Linkedin => ['linkedin.com'],
        };
    }
}
