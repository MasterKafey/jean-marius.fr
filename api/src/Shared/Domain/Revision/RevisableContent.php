<?php

declare(strict_types=1);

namespace App\Shared\Domain\Revision;

/**
 * Contenu éditable qui peut faire l'objet d'une révision en attente. Les
 * implémentations ne se comparent qu'à leur propre classe : un autre type
 * lève une \LogicException (erreur de programmation).
 */
interface RevisableContent
{
    public function equals(RevisableContent $other): bool;

    /**
     * Noms des champs qui diffèrent, par ordre alphabétique (journal d'audit, diff).
     *
     * @return list<string>
     */
    public function changedFields(RevisableContent $other): array;

    /**
     * Reporte sur ce contenu (une révision construite sur $oldBase) les champs
     * que $newBase a changés, sauf ceux que la révision avait elle-même
     * modifiés : sur un conflit, la valeur de la révision est gardée.
     */
    public function rebase(RevisableContent $oldBase, RevisableContent $newBase): static;
}
