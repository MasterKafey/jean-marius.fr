<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * Décode le corps JSON d'une requête d'écriture.
 */
final class JsonBody
{
    private function __construct() {}

    /**
     * Un JSON mal formé, trop profond ou qui n'est ni un objet ni un tableau
     * donne 400 invalid_request (via JsonErrorListener). Un tableau vide est
     * accepté comme un objet vide : PHP ne distingue pas [] de {}.
     *
     * @param int<1, max> $depth profondeur maximale acceptée
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidJsonBody
     */
    public static function decode(Request $request, int $depth = 3): array
    {
        try {
            $payload = json_decode($request->getContent(), true, $depth, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidJsonBody('Corps JSON invalide.', 0, $e);
        }

        return \is_array($payload) ? $payload : throw new InvalidJsonBody('Le corps doit être un objet JSON.');
    }

    /**
     * Comme decode(), mais les objets JSON restent des \stdClass : {} et []
     * se distinguent, ce que demande une forme stricte (App\Shared\Application\Json\Shape).
     * Le corps doit être un objet : une liste, même vide, donne 400.
     *
     * @param int<1, max> $depth profondeur maximale acceptée
     *
     * @throws InvalidJsonBody
     */
    public static function decodeObject(Request $request, int $depth = 3): \stdClass
    {
        try {
            $payload = json_decode($request->getContent(), false, $depth, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidJsonBody('Corps JSON invalide.', 0, $e);
        }

        return $payload instanceof \stdClass ? $payload : throw new InvalidJsonBody('Le corps doit être un objet JSON.');
    }
}
