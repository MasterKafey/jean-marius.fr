<?php

declare(strict_types=1);

namespace App\Portfolio\Domain;

use App\Shared\Domain\InvalidSlug;
use App\Shared\Domain\Link;
use App\Shared\Domain\Revision\RevisableContent;
use App\Shared\Domain\Slug;
use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * Contenu éditable d'une étude de cas. Comme pour un article, la validité se
 * lit avec violations() : elle n'est pas vérifiée à la construction, car un
 * brouillon peut être incomplet.
 */
final readonly class CaseStudyContent implements RevisableContent
{
    public const int TITLE_MAX = 120;
    public const int SEO_TITLE_MAX = 70;
    public const int DESCRIPTION_MAX = 160;
    public const int CLIENT_MAX = 80;
    public const int PERIOD_MAX = 40;
    public const int ROLE_MAX = 80;
    public const int SUMMARY_MAX = 300;
    public const int BODY_MAX = 100_000;
    public const int STACK_MAX = 20;
    public const int STACK_ITEM_MAX = 40;
    public const int FIGURES_MAX = 8;
    public const int ALT_MAX = 200;
    public const int LINKS_MAX = 5;

    private const array FIELDS = [
        'title', 'seoTitle', 'slug', 'description', 'client', 'period', 'role', 'summary', 'body',
        'stack', 'figures', 'coverMediaId', 'coverAlt', 'links',
    ];

    public string $title;
    public ?string $seoTitle;
    public string $description;
    public ?string $client;
    public ?string $period;
    public ?string $role;
    public string $summary;
    public string $body;
    /** @var list<string> */
    public array $stack;
    public ?string $coverMediaId;
    public ?string $coverAlt;

    /**
     * @param list<string> $stack
     * @param list<Figure> $figures
     * @param list<Link>   $links
     */
    public function __construct(
        string $title,
        public Slug $slug,
        ?string $seoTitle = null,
        string $description = '',
        ?string $client = null,
        ?string $period = null,
        ?string $role = null,
        string $summary = '',
        string $body = '',
        array $stack = [],
        public array $figures = [],
        ?string $coverMediaId = null,
        ?string $coverAlt = null,
        public array $links = [],
    ) {
        $this->title = Fields::clean($title);
        $this->seoTitle = $this->nullIfEmpty($seoTitle);
        $this->description = Fields::clean($description);
        $this->client = $this->nullIfEmpty($client);
        $this->period = $this->nullIfEmpty($period);
        $this->role = $this->nullIfEmpty($role);
        $this->summary = Fields::clean($summary);
        $this->body = Fields::clean($body);
        $this->stack = array_map(Fields::clean(...), $stack);
        $this->coverMediaId = $this->nullIfEmpty($coverMediaId);
        $this->coverAlt = $this->nullIfEmpty($coverAlt);
    }

    /**
     * Lecture tolérante, comme PageContent::fromArray : une clé absente ou
     * d'un autre type vaut vide, et violations() le signale. Seul le slug,
     * sans lequel l'étude de cas n'a pas d'adresse, doit être valide.
     *
     * @param array<mixed> $data forme de toArray()
     *
     * @throws InvalidCaseStudy slug absent ou au mauvais format
     */
    public static function fromArray(array $data): self
    {
        try {
            $slug = Slug::fromString(Fields::text($data, 'slug'));
        } catch (InvalidSlug $e) {
            throw InvalidCaseStudy::withViolations($e->violations);
        }

        return new self(
            title: Fields::text($data, 'title'),
            slug: $slug,
            seoTitle: Fields::optionalText($data, 'seoTitle'),
            description: Fields::text($data, 'description'),
            client: Fields::optionalText($data, 'client'),
            period: Fields::optionalText($data, 'period'),
            role: Fields::optionalText($data, 'role'),
            summary: Fields::text($data, 'summary'),
            body: Fields::text($data, 'body'),
            stack: Fields::texts($data, 'stack'),
            figures: array_map(Figure::fromArray(...), Fields::maps($data, 'figures')),
            coverMediaId: Fields::optionalText($data, 'coverMediaId'),
            coverAlt: Fields::optionalText($data, 'coverAlt'),
            links: array_map(Link::fromArray(...), Fields::maps($data, 'links')),
        );
    }

    /**
     * Forme canonique : persistance, API et comparaison.
     *
     * @return array{
     *     title: string, seoTitle: ?string, slug: string, description: string, client: ?string,
     *     period: ?string, role: ?string, summary: string, body: string, stack: list<string>,
     *     figures: list<array<string, mixed>>, coverMediaId: ?string, coverAlt: ?string,
     *     links: list<array{label: string, href: string}>
     * }
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'seoTitle' => $this->seoTitle,
            'slug' => $this->slug->value,
            'description' => $this->description,
            'client' => $this->client,
            'period' => $this->period,
            'role' => $this->role,
            'summary' => $this->summary,
            'body' => $this->body,
            'stack' => $this->stack,
            'figures' => $this->figuresArray($this->figures),
            'coverMediaId' => $this->coverMediaId,
            'coverAlt' => $this->coverAlt,
            'links' => $this->linksArray($this->links),
        ];
    }

    /**
     * @param array<string, mixed> $fields clés de contenu uniquement ; "slug" accepte un Slug ou une chaîne,
     *                                     "stack" une liste de textes, "figures" et "links" une liste
     *                                     d'objets (Figure, Link) ou de tableaux (forme de toArray())
     *
     * @throws \InvalidArgumentException clé inconnue ou type inattendu (erreur de programmation)
     * @throws InvalidCaseStudy          slug au mauvais format
     */
    public function withChanges(array $fields): self
    {
        $unknown = array_diff(array_keys($fields), self::FIELDS);
        if ([] !== $unknown) {
            throw new \InvalidArgumentException(\sprintf('Champ inconnu : %s.', implode(', ', $unknown)));
        }

        return new self(
            title: $this->text($fields, 'title', $this->title),
            slug: $this->slugFrom($fields),
            seoTitle: $this->optional($fields, 'seoTitle', $this->seoTitle),
            description: $this->text($fields, 'description', $this->description),
            client: $this->optional($fields, 'client', $this->client),
            period: $this->optional($fields, 'period', $this->period),
            role: $this->optional($fields, 'role', $this->role),
            summary: $this->text($fields, 'summary', $this->summary),
            body: $this->text($fields, 'body', $this->body),
            stack: \array_key_exists('stack', $fields) ? Fields::texts(['stack' => $this->list($fields, 'stack')], 'stack') : $this->stack,
            figures: \array_key_exists('figures', $fields) ? array_map(
                static fn(mixed $figure): Figure => $figure instanceof Figure ? $figure : Figure::fromArray(\is_array($figure) ? $figure : []),
                $this->list($fields, 'figures'),
            ) : $this->figures,
            coverMediaId: $this->optional($fields, 'coverMediaId', $this->coverMediaId),
            coverAlt: $this->optional($fields, 'coverAlt', $this->coverAlt),
            links: \array_key_exists('links', $fields) ? array_map(
                static fn(mixed $link): Link => $link instanceof Link ? $link : Link::fromArray(\is_array($link) ? $link : []),
                $this->list($fields, 'links'),
            ) : $this->links,
        );
    }

    /**
     * @param bool               $forPublication ajoute les règles de complétude (relecture et publication)
     * @param \DateTimeImmutable $at             date de la modification : aucun chiffre ne peut être daté après
     *
     * @return list<array{field: string, message: string}>
     */
    public function violations(bool $forPublication, \DateTimeImmutable $at): array
    {
        $violations = new Violations();

        if ('' === $this->title) {
            $violations->add('title', 'Le titre est obligatoire.');
        }
        $violations->maxLength('title', $this->title, self::TITLE_MAX);
        $violations->maxLength('seoTitle', $this->seoTitle, self::SEO_TITLE_MAX);
        $violations->maxLength('description', $this->description, self::DESCRIPTION_MAX);
        $violations->maxLength('client', $this->client, self::CLIENT_MAX);
        $violations->maxLength('period', $this->period, self::PERIOD_MAX);
        $violations->maxLength('role', $this->role, self::ROLE_MAX);
        $violations->maxLength('summary', $this->summary, self::SUMMARY_MAX);
        $violations->maxLength('body', $this->body, self::BODY_MAX);
        $violations->count('stack', \count($this->stack), 0, self::STACK_MAX);
        foreach ($this->stack as $index => $item) {
            $violations->required(\sprintf('stack[%d]', $index), $item, self::STACK_ITEM_MAX);
        }
        $violations->count('figures', \count($this->figures), 0, self::FIGURES_MAX);
        foreach ($this->figures as $index => $figure) {
            $violations->merge($figure->violations(\sprintf('figures[%d]', $index), $at));
        }
        $violations->maxLength('coverAlt', $this->coverAlt, self::ALT_MAX);
        $violations->count('links', \count($this->links), 0, self::LINKS_MAX);
        foreach ($this->links as $index => $link) {
            $violations->merge($link->violations(\sprintf('links[%d]', $index)));
        }

        if ($forPublication) {
            $this->checkCompleteness($violations);
        }

        return $violations->all();
    }

    /**
     * Texte Markdown du corps, avec sa longueur maximale : l'application y
     * applique le contrôle des images (SiteImages), comme pour les pages.
     *
     * @return list<array{field: string, markdown: string, maxLength: int}>
     */
    public function markdownFields(): array
    {
        return [['field' => 'body', 'markdown' => $this->body, 'maxLength' => self::BODY_MAX]];
    }

    /**
     * @throws \LogicException $other n'est pas un CaseStudyContent
     */
    #[\Override]
    public function equals(RevisableContent $other): bool
    {
        return [] === $this->changedFields($other);
    }

    /**
     * Noms des champs qui diffèrent, par ordre alphabétique (journal d'audit, diff).
     * Chiffres et liens se comparent par valeur.
     *
     * @return list<string>
     *
     * @throws \LogicException $other n'est pas un CaseStudyContent
     */
    #[\Override]
    public function changedFields(RevisableContent $other): array
    {
        $other = $this->same($other);
        $differs = [
            'body' => $this->body !== $other->body,
            'client' => $this->client !== $other->client,
            'coverAlt' => $this->coverAlt !== $other->coverAlt,
            'coverMediaId' => $this->coverMediaId !== $other->coverMediaId,
            'description' => $this->description !== $other->description,
            'figures' => $this->figuresArray($this->figures) !== $this->figuresArray($other->figures),
            'links' => $this->linksArray($this->links) !== $this->linksArray($other->links),
            'period' => $this->period !== $other->period,
            'role' => $this->role !== $other->role,
            'seoTitle' => $this->seoTitle !== $other->seoTitle,
            'slug' => !$this->slug->equals($other->slug),
            'stack' => $this->stack !== $other->stack,
            'summary' => $this->summary !== $other->summary,
            'title' => $this->title !== $other->title,
        ];

        return array_keys(array_filter($differs));
    }

    /**
     * Reporte sur ce contenu (une révision construite sur $oldBase) les champs
     * que $newBase a changés, sauf ceux que la révision avait elle-même
     * modifiés : sur un conflit, la valeur de la révision est gardée. Les
     * listes (stack, figures, links) sont reportées d'un bloc.
     *
     * @throws \LogicException $oldBase ou $newBase n'est pas un CaseStudyContent
     */
    #[\Override]
    public function rebase(RevisableContent $oldBase, RevisableContent $newBase): static
    {
        $oldBase = $this->same($oldBase);
        $newBase = $this->same($newBase);
        $carried = array_diff($oldBase->changedFields($newBase), $oldBase->changedFields($this));

        return $this->withChanges(array_intersect_key($newBase->values(), array_flip($carried)));
    }

    private function checkCompleteness(Violations $violations): void
    {
        if ('' === $this->description) {
            $violations->add('description', 'La description est obligatoire pour publier.');
        }
        if ('' === $this->summary) {
            $violations->add('summary', 'Le résumé est obligatoire pour publier.');
        }
        if ('' === $this->body) {
            $violations->add('body', 'Le contenu est obligatoire pour publier.');
        }
        if (null !== $this->coverMediaId && null === $this->coverAlt) {
            $violations->add('coverAlt', "Décrivez l'image de couverture.");
        }
    }

    private function same(RevisableContent $other): self
    {
        return $other instanceof self ? $other : throw new \LogicException(\sprintf('Un CaseStudyContent ne se compare pas à un %s.', $other::class));
    }

    /**
     * @return array<string, mixed>
     */
    private function values(): array
    {
        return [
            'title' => $this->title,
            'seoTitle' => $this->seoTitle,
            'slug' => $this->slug,
            'description' => $this->description,
            'client' => $this->client,
            'period' => $this->period,
            'role' => $this->role,
            'summary' => $this->summary,
            'body' => $this->body,
            'stack' => $this->stack,
            'figures' => $this->figures,
            'coverMediaId' => $this->coverMediaId,
            'coverAlt' => $this->coverAlt,
            'links' => $this->links,
        ];
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws InvalidCaseStudy slug au mauvais format
     */
    private function slugFrom(array $fields): Slug
    {
        $slug = \array_key_exists('slug', $fields) ? $fields['slug'] : $this->slug;
        if (\is_string($slug)) {
            try {
                return Slug::fromString($slug);
            } catch (InvalidSlug $e) {
                throw InvalidCaseStudy::withViolations($e->violations);
            }
        }

        return $slug instanceof Slug ? $slug : throw new \InvalidArgumentException('Le slug doit être un Slug ou une chaîne.');
    }

    /**
     * @param list<Figure> $figures
     *
     * @return list<array<string, mixed>>
     */
    private function figuresArray(array $figures): array
    {
        return array_map(static fn(Figure $figure): array => $figure->toArray(), $figures);
    }

    /**
     * @param list<Link> $links
     *
     * @return list<array{label: string, href: string}>
     */
    private function linksArray(array $links): array
    {
        return array_map(static fn(Link $link): array => $link->toArray(), $links);
    }

    private function nullIfEmpty(?string $value): ?string
    {
        $trimmed = Fields::clean($value ?? '');

        return '' === $trimmed ? null : $trimmed;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return list<mixed>
     */
    private function list(array $fields, string $key): array
    {
        return \is_array($fields[$key]) ? array_values($fields[$key]) : throw new \InvalidArgumentException(\sprintf('Le champ %s doit être une liste.', $key));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function text(array $fields, string $key, string $current): string
    {
        if (!\array_key_exists($key, $fields)) {
            return $current;
        }

        return \is_string($fields[$key]) ? $fields[$key] : throw new \InvalidArgumentException(\sprintf('Le champ %s doit être une chaîne.', $key));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function optional(array $fields, string $key, ?string $current): ?string
    {
        if (!\array_key_exists($key, $fields)) {
            return $current;
        }
        if (null !== $fields[$key] && !\is_string($fields[$key])) {
            throw new \InvalidArgumentException(\sprintf('Le champ %s doit être une chaîne ou null.', $key));
        }

        return $fields[$key];
    }
}
