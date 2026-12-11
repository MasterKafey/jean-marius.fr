<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Doctrine;

use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Revision\PendingRevision;
use App\Shared\Domain\Revision\RevisableContent;

/**
 * Révision en attente dans une colonne jsonb : le contenu proposé sous sa
 * forme toArray(), l'auteur et la date (à la microseconde, avec son décalage).
 *
 * @template C of RevisableContent
 *
 * @extends JsonbDocumentType<PendingRevision<C>>
 */
abstract class PendingRevisionType extends JsonbDocumentType
{
    private const string DATE_FORMAT = 'Y-m-d\TH:i:s.uP';

    /**
     * @param C $content
     *
     * @return array<mixed>
     */
    abstract protected function contentToArray(RevisableContent $content): array;

    /**
     * @param array<mixed> $data
     *
     * @return C
     *
     * @throws \Exception contenu refusé par le domaine
     */
    abstract protected function contentFromArray(array $data): RevisableContent;

    #[\Override]
    protected function className(): string
    {
        return PendingRevision::class;
    }

    #[\Override]
    protected function toArray(object $value): array
    {
        return [
            'content' => $this->contentToArray($value->content),
            'authorId' => $value->authorId,
            'authorRole' => $value->authorRole->value,
            'createdAt' => $value->createdAt->format(self::DATE_FORMAT),
        ];
    }

    /**
     * Lecture stricte de l'enveloppe : auteur, rôle et date sont écrits par
     * l'application, jamais saisis ; le contenu suit la lecture tolérante du domaine.
     */
    #[\Override]
    protected function fromArray(array $data): object
    {
        $content = $data['content'] ?? null;
        $authorId = $data['authorId'] ?? null;
        $authorRole = $data['authorRole'] ?? null;
        $createdAt = $data['createdAt'] ?? null;
        if (!\is_array($content) || !\is_string($authorId) || !\is_string($authorRole) || !\is_string($createdAt)) {
            throw new \UnexpectedValueException('Révision incomplète : content, authorId, authorRole et createdAt sont attendus.');
        }
        $date = \DateTimeImmutable::createFromFormat('!' . self::DATE_FORMAT, $createdAt);
        if (!$date instanceof \DateTimeImmutable) {
            throw new \UnexpectedValueException(\sprintf('Date de révision invalide : %s.', $createdAt));
        }

        return new PendingRevision($this->contentFromArray($content), $authorId, ActorRole::from($authorRole), $date);
    }
}
