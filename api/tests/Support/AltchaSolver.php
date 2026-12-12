<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Résout un défi ALTCHA comme le widget : cherche par force brute le nombre n
 * tel que sha256(salt . n) vaut le défi, puis renvoie la charge utile en
 * base64 JSON {algorithm, challenge, number, salt, signature}. Les tests
 * injectent un petit maxnumber (CONTACT_ALTCHA_MAX_NUMBER) pour rester rapides.
 */
final class AltchaSolver
{
    private function __construct() {}

    /**
     * @param array<mixed> $challenge réponse de GET /api/contact/challenge
     */
    public static function solve(array $challenge): string
    {
        $salt = $challenge['salt'] ?? null;
        $hash = $challenge['challenge'] ?? null;
        $max = $challenge['maxnumber'] ?? null;
        if (!\is_string($salt) || !\is_string($hash) || !\is_int($max)) {
            throw new \InvalidArgumentException('Défi ALTCHA mal formé.');
        }
        for ($number = 0; $number <= $max; ++$number) {
            if (hash('sha256', $salt . $number) === $hash) {
                return self::payload([
                    'algorithm' => $challenge['algorithm'] ?? null,
                    'challenge' => $hash,
                    'number' => $number,
                    'salt' => $salt,
                    'signature' => $challenge['signature'] ?? null,
                ]);
            }
        }

        throw new \RuntimeException('Défi ALTCHA sans solution jusqu\'à maxnumber.');
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function payload(array $fields): string
    {
        return base64_encode(json_encode($fields, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    public static function decode(string $payload): array
    {
        $json = base64_decode($payload, true);
        if (false === $json) {
            throw new \InvalidArgumentException('Charge utile ALTCHA hors base64.');
        }
        $fields = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        if (!\is_array($fields)) {
            throw new \InvalidArgumentException('Charge utile ALTCHA mal formée.');
        }
        $named = [];
        foreach ($fields as $name => $value) {
            $named[(string) $name] = $value;
        }

        return $named;
    }
}
