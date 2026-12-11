<?php

declare(strict_types=1);

namespace App\Shared\Domain\Revision;

/**
 * Résultat d'une modification calculé par RevisionRules : l'agrégat applique
 * le contenu en ligne et la révision en attente, puis enregistre ses
 * événements (champs changés, révision retirée).
 *
 * @template C of RevisableContent
 */
final readonly class RevisionStep
{
    /**
     * @param C                       $live          contenu en ligne après la modification
     * @param PendingRevision<C>|null $pending       révision en attente après la modification
     * @param list<string>            $changedFields champs changés par rapport au contenu en ligne d'avant
     * @param bool                    $withdrawn     une révision en attente a été retirée
     */
    public function __construct(
        public EditOutcome $outcome,
        public RevisableContent $live,
        public ?PendingRevision $pending,
        public array $changedFields,
        public bool $withdrawn,
    ) {}
}
