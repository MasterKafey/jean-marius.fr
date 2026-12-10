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
     * Empreinte factice, de même algorithme et même coût que les vraies, à
     * vérifier quand le compte n'existe pas : la durée de réponse ne révèle
     * alors pas l'existence d'un compte.
     */
    public function dummyHash(): string;
}
