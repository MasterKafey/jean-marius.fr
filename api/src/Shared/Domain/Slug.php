<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Identifiant d'URL d'un contenu : article, catégorie, étude de cas.
 */
final readonly class Slug
{
    public const int MAX_LENGTH = 100;
    private const string PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';
    private const string PATTERN_MESSAGE = 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.';

    /** Table explicite : le domaine reste pur, sans intl ni iconv. */
    private const array TRANSLITERATION = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
        'æ' => 'ae', 'ç' => 'c',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ñ' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
        'œ' => 'oe',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        'ý' => 'y', 'ÿ' => 'y',
        'ß' => 'ss',
    ];

    private function __construct(public string $value) {}

    /**
     * @throws InvalidSlug
     */
    public static function fromString(string $value): self
    {
        if (1 !== preg_match(self::PATTERN, $value)) {
            throw InvalidSlug::because(self::PATTERN_MESSAGE);
        }
        if (\strlen($value) > self::MAX_LENGTH) {
            throw InvalidSlug::because(\sprintf('%d caractères maximum.', self::MAX_LENGTH));
        }

        return new self($value);
    }

    /**
     * @throws InvalidSlug si le titre ne donne aucun caractère exploitable
     */
    public static function fromTitle(string $title): self
    {
        $ascii = strtr(mb_strtolower($title), self::TRANSLITERATION);
        $dashed = trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-');
        $slug = rtrim(substr($dashed, 0, self::MAX_LENGTH), '-');

        return self::fromString($slug);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
