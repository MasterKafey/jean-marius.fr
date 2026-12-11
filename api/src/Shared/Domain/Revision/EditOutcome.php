<?php

declare(strict_types=1);

namespace App\Shared\Domain\Revision;

/**
 * Résultat d'une modification : appliquée au contenu en ligne, enregistrée
 * comme révision en attente, ou sans effet (rien n'a changé).
 */
enum EditOutcome: string
{
    case Applied = 'applied';
    case RevisionSaved = 'revision_saved';
    case Unchanged = 'unchanged';
}
