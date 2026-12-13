<?php

declare(strict_types=1);

namespace App\Portfolio\Domain;

use App\Shared\Domain\HttpsUrl;
use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\FigureNumber;
use App\Shared\Domain\Validation\Violations;

/**
 * Chiffre clé d'une étude de cas : valeur, unité, libellé, date du chiffre
 * et source. Comme le contenu, il se construit même invalide ; sa validité
 * se lit avec violations(). La valeur est un nombre (formaté par le front),
 * jamais un texte.
 */
final readonly class Figure
{
    public const float VALUE_MAX = FigureNumber::VALUE_MAX;
    public const int UNIT_MAX = 8;
    public const int LABEL_MAX = 80;
    public const int SOURCE_URL_MAX = 500;

    public const string INVALID_VALUE = FigureNumber::INVALID_VALUE;
    public const string VALUE_TOO_LARGE = FigureNumber::VALUE_TOO_LARGE;
    public const string TOO_MANY_DECIMALS = FigureNumber::TOO_MANY_DECIMALS;
    public const string INVALID_DATE = 'Date invalide.';
    public const string FUTURE_DATE = 'La date ne peut pas être dans le futur.';
    public const string INVALID_SOURCE_URL = HttpsUrl::INVALID;

    private const string TIMEZONE = 'Europe/Paris';

    /** Valeur absente ou d'un autre type que nombre dans la saisie : null, signalé par violations(). */
    public int|float|null $value;
    public ?string $unit;
    public string $label;
    /** Date du chiffre, AAAA-MM-JJ. */
    public string $asOf;
    public ?string $sourceUrl;

    public function __construct(
        int|float|null $value,
        string $label,
        string $asOf,
        ?string $unit = null,
        public bool $approximate = false,
        ?string $sourceUrl = null,
    ) {
        $this->value = FigureNumber::normalize($value);
        $this->label = Fields::clean($label);
        $this->asOf = Fields::clean($asOf);
        $this->unit = $this->nullIfEmpty($unit);
        $this->sourceUrl = $this->nullIfEmpty($sourceUrl);
    }

    /**
     * @param array<mixed> $data forme de toArray() ; une clé absente ou d'un autre type vaut vide
     */
    public static function fromArray(array $data): self
    {
        $value = $data['value'] ?? null;

        return new self(
            \is_int($value) || \is_float($value) ? $value : null,
            Fields::text($data, 'label'),
            Fields::text($data, 'asOf'),
            Fields::optionalText($data, 'unit'),
            Fields::bool($data, 'approximate'),
            Fields::optionalText($data, 'sourceUrl'),
        );
    }

    /**
     * @return array{value: int|float|null, unit: ?string, approximate: bool, label: string, asOf: string, sourceUrl: ?string}
     */
    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'unit' => $this->unit,
            'approximate' => $this->approximate,
            'label' => $this->label,
            'asOf' => $this->asOf,
            'sourceUrl' => $this->sourceUrl,
        ];
    }

    /**
     * @param \DateTimeImmutable $at date de la modification : le chiffre ne peut pas être daté après (jour à Paris)
     *
     * @return list<array{field: string, message: string}>
     */
    public function violations(string $path, \DateTimeImmutable $at): array
    {
        $violations = new Violations();
        FigureNumber::check($violations, $path . '.value', $this->value);
        $violations->maxLength($path . '.unit', $this->unit, self::UNIT_MAX);
        $violations->required($path . '.label', $this->label, self::LABEL_MAX);
        $this->checkDate($violations, $path . '.asOf', $at);
        $violations->maxLength($path . '.sourceUrl', $this->sourceUrl, self::SOURCE_URL_MAX);
        if (null !== $this->sourceUrl && !HttpsUrl::isValid($this->sourceUrl)) {
            $violations->add($path . '.sourceUrl', self::INVALID_SOURCE_URL);
        }

        return $violations->all();
    }

    private function checkDate(Violations $violations, string $field, \DateTimeImmutable $at): void
    {
        if ('' === $this->asOf) {
            $violations->add($field, Violations::REQUIRED);

            return;
        }
        $timezone = new \DateTimeZone(self::TIMEZONE);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $this->asOf, $timezone);
        if (!$date instanceof \DateTimeImmutable || $date->format('Y-m-d') !== $this->asOf) {
            $violations->add($field, self::INVALID_DATE);
        } elseif ($this->asOf > $at->setTimezone($timezone)->format('Y-m-d')) {
            // Deux dates AAAA-MM-JJ se comparent comme des textes.
            $violations->add($field, self::FUTURE_DATE);
        }
    }

    private function nullIfEmpty(?string $value): ?string
    {
        $trimmed = Fields::clean($value ?? '');

        return '' === $trimmed ? null : $trimmed;
    }
}
