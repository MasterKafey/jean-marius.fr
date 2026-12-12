<?php

declare(strict_types=1);

namespace App\Shared\Domain\Validation;

/**
 * Lecture tolérante d'une saisie JSON décodée : chaque texte est rogné, ses
 * fins de ligne ramenées à LF (clean()), et une valeur absente ou d'un autre type est lue comme vide. La validation
 * (Violations) signale ensuite ce qui manque, avec le chemin du champ.
 */
final class Fields
{
    private function __construct() {}

    /**
     * Fins de ligne ramenées à LF (un formulaire envoie CRLF), puis rognage :
     * un même texte reste égal quel que soit le client qui l'envoie.
     */
    public static function clean(string $value): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $value));
    }

    /**
     * @param array<mixed> $data
     */
    public static function text(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return \is_string($value) ? self::clean($value) : '';
    }

    /**
     * Texte facultatif : vide après rognage, il vaut null.
     *
     * @param array<mixed> $data
     */
    public static function optionalText(array $data, string $key): ?string
    {
        $value = self::text($data, $key);

        return '' === $value ? null : $value;
    }

    /**
     * @param array<mixed> $data
     */
    public static function bool(array $data, string $key): bool
    {
        return true === ($data[$key] ?? null);
    }

    /**
     * @param array<mixed> $data
     */
    public static function int(array $data, string $key): int
    {
        $value = $data[$key] ?? null;

        return \is_int($value) ? $value : 0;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>|null
     */
    public static function map(array $data, string $key): ?array
    {
        $value = $data[$key] ?? null;

        return \is_array($value) ? $value : null;
    }

    /**
     * Liste d'objets ; un élément qui n'en est pas un est lu comme un objet vide.
     *
     * @param array<mixed> $data
     *
     * @return list<array<mixed>>
     */
    public static function maps(array $data, string $key): array
    {
        return array_map(static fn(mixed $item): array => \is_array($item) ? $item : [], self::list($data, $key));
    }

    /**
     * Liste de textes rognés ; un élément qui n'est pas un texte est lu comme vide.
     *
     * @param array<mixed> $data
     *
     * @return list<string>
     */
    public static function texts(array $data, string $key): array
    {
        return array_map(static fn(mixed $item): string => \is_string($item) ? self::clean($item) : '', self::list($data, $key));
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<mixed>
     */
    private static function list(array $data, string $key): array
    {
        return array_values(self::map($data, $key) ?? []);
    }
}
