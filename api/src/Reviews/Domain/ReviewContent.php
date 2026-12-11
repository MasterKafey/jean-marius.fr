<?php

declare(strict_types=1);

namespace App\Reviews\Domain;

use App\Shared\Domain\HttpsUrl;
use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * Contenu d'un avis client. Toujours valide : fromArray() et withChanges()
 * refusent une saisie invalide en réunissant toutes ses violations. Les
 * textes sont rognés ; un texte facultatif vide vaut null. Le lien vers
 * l'avis d'origine est obligatoire et doit mener à la plateforme choisie.
 */
final readonly class ReviewContent
{
    public const int TEXT_MAX = 1000;
    public const int AUTHOR_MAX = 80;
    public const int AUTHOR_ROLE_MAX = 120;
    public const int SOURCE_URL_MAX = 500;
    public const int RATING_MIN = 1;
    public const int RATING_MAX = 5;

    public const string INVALID_VALUE = 'Valeur invalide.';
    public const string INVALID_DATE = 'Date invalide.';
    public const string FUTURE_DATE = 'La date ne peut pas être dans le futur.';
    public const string FOREIGN_SOURCE_URL = "Le lien doit mener à l'avis sur %s.";

    private const string TIMEZONE = 'Europe/Paris';

    private const array FIELDS = ['text', 'author', 'authorRole', 'source', 'sourceUrl', 'rating', 'receivedOn'];

    /**
     * @param \DateTimeImmutable|null $receivedOn jour de réception, minuit à Paris
     */
    private function __construct(
        public string $text,
        public string $author,
        public ?string $authorRole,
        public ReviewSource $source,
        public string $sourceUrl,
        public ?int $rating,
        public ?\DateTimeImmutable $receivedOn,
    ) {}

    /**
     * Lecture tolérante (voir Fields) : une valeur d'un autre type est lue
     * comme absente. L'adaptateur HTTP refuse ces valeurs avant d'arriver ici.
     *
     * @param array<mixed>       $data forme de toArray()
     * @param \DateTimeImmutable $at   date de la saisie : l'avis ne peut pas avoir été reçu après (jour à Paris)
     *
     * @throws InvalidReview
     */
    public static function fromArray(array $data, \DateTimeImmutable $at): self
    {
        $violations = new Violations();

        $text = Fields::text($data, 'text');
        $violations->required('text', $text, self::TEXT_MAX);
        $author = Fields::text($data, 'author');
        $violations->required('author', $author, self::AUTHOR_MAX);
        $authorRole = Fields::optionalText($data, 'authorRole');
        $violations->maxLength('authorRole', $authorRole, self::AUTHOR_ROLE_MAX);
        $source = self::source(Fields::text($data, 'source'), $violations);
        $sourceUrl = Fields::text($data, 'sourceUrl');
        self::checkSourceUrl($sourceUrl, $source, $violations);
        $rating = $data['rating'] ?? null;
        $rating = \is_int($rating) ? $rating : null;
        if (null !== $rating && ($rating < self::RATING_MIN || $rating > self::RATING_MAX)) {
            $violations->add('rating', self::INVALID_VALUE);
        }
        $receivedOn = self::receivedOn(Fields::optionalText($data, 'receivedOn'), $at, $violations);

        if ([] !== $violations->all() || !$source instanceof ReviewSource) {
            throw InvalidReview::withViolations($violations->all());
        }

        return new self($text, $author, $authorRole, $source, $sourceUrl, $rating, $receivedOn);
    }

    /**
     * @param array<string, mixed> $changes clés de toArray() uniquement ; les autres champs sont gardés
     *
     * @throws \InvalidArgumentException clé inconnue (erreur de programmation)
     * @throws InvalidReview
     */
    public function withChanges(array $changes, \DateTimeImmutable $at): self
    {
        $unknown = array_diff(array_keys($changes), self::FIELDS);
        if ([] !== $unknown) {
            throw new \InvalidArgumentException(\sprintf('Champ inconnu : %s.', implode(', ', $unknown)));
        }

        return self::fromArray([...$this->toArray(), ...$changes], $at);
    }

    /**
     * @return array{text: string, author: string, authorRole: ?string, source: string, sourceUrl: string, rating: ?int, receivedOn: ?string}
     */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'author' => $this->author,
            'authorRole' => $this->authorRole,
            'source' => $this->source->value,
            'sourceUrl' => $this->sourceUrl,
            'rating' => $this->rating,
            'receivedOn' => $this->receivedOn?->format('Y-m-d'),
        ];
    }

    /**
     * Noms des champs qui diffèrent, par ordre alphabétique (journal d'audit).
     *
     * @return list<string>
     */
    public function changedFields(self $other): array
    {
        $mine = $this->toArray();
        $theirs = $other->toArray();
        // sort() renumérote les clés : le résultat est une liste.
        $fields = array_filter(self::FIELDS, static fn(string $field): bool => $mine[$field] !== $theirs[$field]);
        sort($fields);

        return $fields;
    }

    private static function source(string $value, Violations $violations): ?ReviewSource
    {
        if ('' === $value) {
            $violations->add('source', Violations::REQUIRED);

            return null;
        }
        $source = ReviewSource::tryFrom($value);
        if (!$source instanceof ReviewSource) {
            $violations->add('source', self::INVALID_VALUE);
        }

        return $source;
    }

    /**
     * Obligatoire, https:// avec un hôte, et sur un domaine de la plateforme
     * (vérifié seulement quand l'adresse et la plateforme sont valides).
     */
    private static function checkSourceUrl(string $url, ?ReviewSource $source, Violations $violations): void
    {
        if ('' === $url) {
            $violations->add('sourceUrl', Violations::REQUIRED);

            return;
        }
        $violations->maxLength('sourceUrl', $url, self::SOURCE_URL_MAX);
        if (!HttpsUrl::isValid($url)) {
            $violations->add('sourceUrl', HttpsUrl::INVALID);
        } elseif ($source instanceof ReviewSource && !$source->isHostOf($url)) {
            $violations->add('sourceUrl', \sprintf(self::FOREIGN_SOURCE_URL, $source->label()));
        }
    }

    /**
     * Une date AAAA-MM-JJ réelle (pas de 30 février), au plus le jour de $at à Paris.
     */
    private static function receivedOn(?string $value, \DateTimeImmutable $at, Violations $violations): ?\DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }
        $timezone = new \DateTimeZone(self::TIMEZONE);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        if (!$date instanceof \DateTimeImmutable || $date->format('Y-m-d') !== $value) {
            $violations->add('receivedOn', self::INVALID_DATE);

            return null;
        }
        // Deux dates AAAA-MM-JJ se comparent comme des textes.
        if ($value > $at->setTimezone($timezone)->format('Y-m-d')) {
            $violations->add('receivedOn', self::FUTURE_DATE);
        }

        return $date;
    }
}
