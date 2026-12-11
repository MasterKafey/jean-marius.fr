<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * Type JSON attendu pour un champ d'une requête (voir RequestShape). Un
 * nombre entier n'est accepté que s'il est écrit sans décimale (4, pas 4.0) ;
 * un objet vide se décode comme une liste vide et passe pour les deux.
 */
enum JsonType
{
    case String;
    case NullableString;
    case Int;
    case NullableInt;
    case Number;
    case NullableNumber;
    case Bool;
    case Object;
    case List;

    public function accepts(mixed $value): bool
    {
        return match ($this) {
            self::String => \is_string($value),
            self::NullableString => null === $value || \is_string($value),
            self::Int => \is_int($value),
            self::NullableInt => null === $value || \is_int($value),
            self::Number => \is_int($value) || \is_float($value),
            self::NullableNumber => null === $value || \is_int($value) || \is_float($value),
            self::Bool => \is_bool($value),
            self::Object => \is_array($value) && ([] === $value || !array_is_list($value)),
            self::List => \is_array($value) && array_is_list($value),
        };
    }
}
