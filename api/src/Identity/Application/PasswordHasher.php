<?php

declare(strict_types=1);

namespace App\Identity\Application;

/**
 * Port de hachage des mots de passe (implémenté en infrastructure).
 */
interface PasswordHasher
{
    public function hash(#[\SensitiveParameter] string $plainPassword): string;

    /**
     * Vérification en temps constant vis-à-vis du mot de passe.
     */
    public function verify(string $hash, #[\SensitiveParameter] string $plainPassword): bool;

    /**
     * Vrai si l'empreinte a été produite avec d'autres paramètres (algorithme,
     * coût) que ceux configurés : elle est à recalculer à la prochaine
     * connexion réussie.
     */
    public function needsRehash(string $hash): bool;

    /**
     * Empreinte factice, de même algorithme et même coût que les vraies, à
     * vérifier quand le compte n'existe pas : la durée de réponse ne révèle
     * alors pas l'existence d'un compte.
     */
    public function dummyHash(): string;
}
