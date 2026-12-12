<?php

declare(strict_types=1);

namespace App\Shared\Domain\Revision;

use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Forbidden;

/**
 * Règle centrale des contenus publiés : la modification de l'agent, ou de
 * Jean s'il le demande, devient l'unique révision en attente et ne touche
 * jamais le contenu en ligne. Ailleurs, elle s'applique directement. Règles
 * pures : l'agrégat valide le contenu, applique le résultat et enregistre
 * ses événements.
 */
final class RevisionRules
{
    private function __construct() {}

    /**
     * Jean ne propose pas de révision par-dessus une révision en attente : son
     * formulaire part du contenu en ligne, et l'enregistrer effacerait la
     * révision sans qu'il l'ait relue. Vérifié avant la validation du contenu.
     *
     * @template C of RevisableContent
     *
     * @param PendingRevision<C>|null $pending
     *
     * @throws RevisionPending
     */
    public static function routesToRevision(bool $online, bool $asRevision, Actor $actor, ?PendingRevision $pending): bool
    {
        $toRevision = $online && ($asRevision || ActorRole::Agent === $actor->role);
        if ($toRevision && ActorRole::Owner === $actor->role && $pending instanceof PendingRevision) {
            throw RevisionPending::create();
        }

        return $toRevision;
    }

    /**
     * Contenu sur lequel la modification s'applique : la révision en attente
     * s'il y en a une et que la modification en est une, sinon le contenu en ligne.
     *
     * @template C of RevisableContent
     *
     * @param C                       $live
     * @param PendingRevision<C>|null $pending
     *
     * @return C
     */
    public static function base(RevisableContent $live, ?PendingRevision $pending, bool $toRevision): RevisableContent
    {
        return $toRevision ? ($pending->content ?? $live) : $live;
    }

    /**
     * @template C of RevisableContent
     *
     * @param C                       $live
     * @param PendingRevision<C>|null $pending
     * @param C                       $new     contenu complet modifié, construit sur base()
     *
     * @return RevisionStep<C>
     */
    public static function edit(RevisableContent $live, ?PendingRevision $pending, RevisableContent $new, bool $toRevision, Actor $actor, \DateTimeImmutable $at): RevisionStep
    {
        if ($toRevision && $new->equals($live)) {
            // Revenir exactement au contenu en ligne retire la révision : jamais de révision vide.
            return new RevisionStep(EditOutcome::Unchanged, $live, null, [], $pending instanceof PendingRevision);
        }
        if ($new->equals(self::base($live, $pending, $toRevision))) {
            return new RevisionStep(EditOutcome::Unchanged, $live, $pending, [], false);
        }

        if ($toRevision) {
            $revision = new PendingRevision($new, $actor->accountId, $actor->role, $at);

            return new RevisionStep(EditOutcome::RevisionSaved, $live, $revision, $live->changedFields($new), false);
        }

        $rebased = self::rebase($pending, $live, $new);

        return new RevisionStep(EditOutcome::Applied, $new, $rebased, $live->changedFields($new), $pending instanceof PendingRevision && !$rebased instanceof PendingRevision);
    }

    /**
     * @throws Forbidden
     */
    public static function assertOwner(Actor $actor): void
    {
        if (ActorRole::Owner !== $actor->role) {
            throw Forbidden::ownerOnly();
        }
    }

    /**
     * Après une modification directe, la révision en attente reprend les champs
     * changés qu'elle n'avait pas touchés ; sur un conflit, elle garde sa
     * valeur (le diff le montre). Si elle rejoint le contenu en ligne, elle est retirée.
     *
     * @template C of RevisableContent
     *
     * @param PendingRevision<C>|null $pending
     * @param C                       $oldLive
     * @param C                       $newLive
     *
     * @return PendingRevision<C>|null
     */
    private static function rebase(?PendingRevision $pending, RevisableContent $oldLive, RevisableContent $newLive): ?PendingRevision
    {
        if (!$pending instanceof PendingRevision) {
            return null;
        }

        $rebased = $pending->content->rebase($oldLive, $newLive);
        if ($rebased->equals($newLive)) {
            return null;
        }

        return new PendingRevision($rebased, $pending->authorId, $pending->authorRole, $pending->createdAt);
    }
}
