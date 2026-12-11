<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * Lien saisi dans un contenu : libellé et cible. La cible est un chemin du
 * site (/… ou #…), une adresse https:// ou mailto: ; tout le reste
 * (javascript:, data:, //hôte, http://…) est refusé.
 */
final readonly class Link
{
    public const int LABEL_MAX = 40;
    public const int HREF_MAX = 500;

    public const string INVALID_HREF = 'Lien invalide : utilisez un chemin du site (/…), une adresse https:// ou mailto:.';

    /**
     * Un chemin qui ne commence pas par // ou /\ (un autre site pour le
     * navigateur), une ancre, https:// suivi d'un hôte, ou mailto: suivi
     * d'une adresse ; jamais d'espace, d'antislash ni de caractère de contrôle.
     */
    private const string HREF = '~^(?:/(?![/\\\\])|#|https://(?=[^/\\\\])|mailto:(?=.))[^\s\\\\\x00-\x1F\x7F]*$~iDu';

    private function __construct(
        public string $label,
        public string $href,
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(Fields::text($data, 'label'), Fields::text($data, 'href'));
    }

    /**
     * Lien facultatif : absent, ou sans libellé ni cible, il vaut null.
     *
     * @param array<mixed>|null $data
     */
    public static function optional(?array $data): ?self
    {
        $link = self::fromArray($data ?? []);

        return '' === $link->label && '' === $link->href ? null : $link;
    }

    /**
     * @return array{label: string, href: string}
     */
    public function toArray(): array
    {
        return ['label' => $this->label, 'href' => $this->href];
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    public function violations(string $path): array
    {
        $violations = new Violations();
        $violations->required($path . '.label', $this->label, self::LABEL_MAX);
        $violations->required($path . '.href', $this->href, self::HREF_MAX);
        if ('' !== $this->href && 1 !== preg_match(self::HREF, $this->href)) {
            $violations->add($path . '.href', self::INVALID_HREF);
        }

        return $violations->all();
    }
}
