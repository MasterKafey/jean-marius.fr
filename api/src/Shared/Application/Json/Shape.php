<?php

declare(strict_types=1);

namespace App\Shared\Application\Json;

/**
 * Forme attendue d'une valeur JSON, à n'importe quelle profondeur. Contrairement
 * à RequestShape (un seul niveau, sur un tableau associatif), la valeur est
 * décodée avec les objets JSON en \stdClass : {} et [] restent distincts.
 *
 * Toute valeur présente du mauvais type, et toute clé inconnue, devient
 * « Valeur invalide. » sur son chemin (blocks[2].items[0].title) : rien n'est
 * ignoré en silence. Une clé absente n'est pas signalée : obligations,
 * longueurs et valeurs permises restent au domaine.
 */
interface Shape
{
    public const string INVALID = 'Valeur invalide.';

    /**
     * @param mixed  $value valeur décodée par json_decode($json, false)
     * @param string $path  chemin de la valeur dans la requête
     *
     * @return list<array{field: string, message: string}>
     */
    public function violations(mixed $value, string $path): array;
}
