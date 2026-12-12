<?php

declare(strict_types=1);

namespace App\Portfolio\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Shared\Domain\RecordsEvents;
use App\Shared\Domain\Revision\EditOutcome;
use App\Shared\Domain\Revision\PendingRevision;
use App\Shared\Domain\Revision\RevisionRules;
use App\Shared\Domain\Revision\StaleVersion;

/**
 * Agrégat étude de cas : contenu et cycle de vie, sur le modèle de
 * l'article (mêmes transitions, mêmes règles de révision). L'horloge est
 * toujours passée en paramètre : $at borne aussi la date des chiffres. La
 * version est portée par l'agrégat mais incrémentée par la persistance
 * (verrou optimiste).
 */
final class CaseStudy
{
    use RecordsEvents;

    private PublicationStatus $status = PublicationStatus::Draft;
    private int $version = 1;
    private ?\DateTimeImmutable $publishedAt = null;
    /** @var PendingRevision<CaseStudyContent>|null */
    private ?PendingRevision $pendingRevision = null;

    /** @var list<string> */
    private array $formerSlugs = [];

    private \DateTimeImmutable $updatedAt;

    /** Dernier changement visible du contenu en ligne (jamais une révision ni un brouillon). */
    private \DateTimeImmutable $contentUpdatedAt;

    private function __construct(
        private readonly string $id,
        private CaseStudyContent $content,
        private readonly \DateTimeImmutable $createdAt,
    ) {
        $this->updatedAt = $createdAt;
        $this->contentUpdatedAt = $createdAt;
    }

    /**
     * Un brouillon peut être incomplet, mais jamais invalide (titre, longueurs).
     *
     * @throws InvalidCaseStudy
     */
    public static function create(string $id, CaseStudyContent $content, Actor $actor, \DateTimeImmutable $at): self
    {
        self::assertValid($content, false, $at);

        $caseStudy = new self($id, $content, $at);
        $caseStudy->record(CaseStudyEvent::created($caseStudy, $actor, $at));

        return $caseStudy;
    }

    /**
     * @throws InvalidCaseStudy contenu incomplet ou transition illégale
     */
    public function submitForReview(Actor $actor, \DateTimeImmutable $at): void
    {
        $this->assertStatusIn([PublicationStatus::Draft]);
        self::assertValid($this->content, true, $at);

        $this->status = PublicationStatus::InReview;
        $this->changed(CaseStudyEvent::submittedForReview($this, $actor, $at));
    }

    /**
     * @throws InvalidCaseStudy
     */
    public function backToDraft(Actor $actor, \DateTimeImmutable $at): void
    {
        $this->assertStatusIn([PublicationStatus::InReview]);

        $this->status = PublicationStatus::Draft;
        $this->changed(CaseStudyEvent::sentBackToDraft($this, $actor, $at));
    }

    /**
     * Sans date : on reprend la date de première publication si l'étude de cas a déjà été en ligne, sinon $at.
     * Une date passée (antidatage) ou future (programmation) est acceptée.
     *
     * @throws Forbidden
     * @throws InvalidCaseStudy
     */
    public function publish(Actor $actor, bool $agentCanPublish, ?\DateTimeImmutable $publishedAt, \DateTimeImmutable $at): void
    {
        if (ActorRole::Agent === $actor->role && !$agentCanPublish) {
            throw Forbidden::agentCannotPublish();
        }
        if (PublicationStatus::Unpublished === $this->status) {
            RevisionRules::assertOwner($actor);
        }
        $this->assertStatusIn([PublicationStatus::Draft, PublicationStatus::InReview, PublicationStatus::Unpublished]);
        self::assertValid($this->content, true, $at);

        $previous = $this->publishedAt;
        if (!$previous instanceof \DateTimeImmutable || $previous > $at) {
            $previous = null;
        }
        $this->publishedAt = $publishedAt ?? $previous ?? $at;
        $this->status = PublicationStatus::Published;
        $this->contentUpdatedAt = $at;
        $this->changed(CaseStudyEvent::published($this, $this->publishedAt, $actor, $at));
    }

    /**
     * @throws Forbidden
     * @throws InvalidCaseStudy
     */
    public function unpublish(Actor $actor, \DateTimeImmutable $at): void
    {
        RevisionRules::assertOwner($actor);
        $this->assertStatusIn([PublicationStatus::Published]);

        $this->status = PublicationStatus::Unpublished;
        $this->contentUpdatedAt = $at;
        $this->changed(CaseStudyEvent::unpublished($this, $actor, $at));
    }

    /**
     * Enregistre la suppression ; l'effacement lui-même est fait par l'application.
     *
     * @throws Forbidden
     * @throws InvalidCaseStudy
     */
    public function markDeleted(Actor $actor, \DateTimeImmutable $at): void
    {
        RevisionRules::assertOwner($actor);
        if (PublicationStatus::Published === $this->status) {
            throw InvalidCaseStudy::because('status', "Dépubliez l'étude de cas avant de la supprimer.");
        }

        $this->record(CaseStudyEvent::deleted($this, $actor, $at));
    }

    /**
     * Règle centrale (voir RevisionRules) : sur une étude de cas publiée (même
     * programmé), la modification de l'agent, ou de Jean s'il le demande,
     * devient l'unique révision en attente et ne touche jamais le contenu en
     * ligne. Ailleurs, elle s'applique directement. La version n'est pas
     * incrémentée ici : la persistance s'en charge (verrou optimiste).
     *
     * @param array<string, mixed> $changes clés de contenu uniquement (voir CaseStudyContent::withChanges)
     *
     * @throws StaleVersion     $expectedVersion n'est plus la version courante (vérifié avant tout)
     * @throws InvalidCaseStudy contenu invalide, ou incomplet pour une étude de cas publiée
     */
    public function edit(array $changes, int $expectedVersion, Actor $actor, bool $asRevision, \DateTimeImmutable $at): EditOutcome
    {
        $this->assertVersion($expectedVersion);

        $online = PublicationStatus::Published === $this->status;
        $toRevision = RevisionRules::routesToRevision($online, $asRevision, $actor, $this->pendingRevision);
        $base = RevisionRules::base($this->content, $this->pendingRevision, $toRevision);

        $new = $this->contentWith($base, $changes, $online, $at);
        self::assertValid($new, $online, $at);

        $step = RevisionRules::edit($this->content, $this->pendingRevision, $new, $toRevision, $actor, $at);
        $this->pendingRevision = $step->pending;
        if (EditOutcome::Applied === $step->outcome) {
            $this->replaceLiveContent($step->live);
            $this->touchLiveContent($at);
            $this->changed(CaseStudyEvent::edited($this, $step->changedFields, $actor, $at));
        }
        if (EditOutcome::RevisionSaved === $step->outcome) {
            $this->changed(CaseStudyEvent::revisionSaved($this, $step->changedFields, $actor, $at));
        }
        if ($step->withdrawn) {
            $this->changed(CaseStudyEvent::revisionWithdrawn($this, $actor, $at));
        }

        return $step->outcome;
    }

    /**
     * Le contenu en ligne est revalidé : une révision rebasée peut être devenue incomplète.
     *
     * @throws StaleVersion     vérifié avant tout : Jean valide la révision qu'il a vue, pas une plus récente
     * @throws Forbidden
     * @throws InvalidCaseStudy aucune révision en attente, ou révision invalide
     */
    public function approveRevision(int $expectedVersion, Actor $actor, \DateTimeImmutable $at): void
    {
        $revision = $this->assertCanDecide($expectedVersion, $actor);
        self::assertValid($revision->content, PublicationStatus::Published === $this->status, $at);

        $fields = $this->content->changedFields($revision->content);
        $this->replaceLiveContent($revision->content);
        $this->touchLiveContent($at);
        $this->pendingRevision = null;
        $this->changed(CaseStudyEvent::revisionApproved($this, $fields, $actor, $at));
    }

    /**
     * @throws StaleVersion     vérifié avant tout
     * @throws Forbidden
     * @throws InvalidCaseStudy aucune révision en attente
     */
    public function rejectRevision(int $expectedVersion, Actor $actor, \DateTimeImmutable $at): void
    {
        $revision = $this->assertCanDecide($expectedVersion, $actor);

        $this->pendingRevision = null;
        $this->changed(CaseStudyEvent::revisionRejected($this, $this->content->changedFields($revision->content), $actor, $at));
    }

    /**
     * @return PendingRevision<CaseStudyContent>|null
     */
    public function pendingRevision(): ?PendingRevision
    {
        return $this->pendingRevision;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function status(): PublicationStatus
    {
        return $this->status;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function content(): CaseStudyContent
    {
        return $this->content;
    }

    public function publishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Dernier changement de l'étude de cas : contenu, statut ou révision en attente.
     */
    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Date du dernier changement de ce que le public voit : publication,
     * dépublication, modification directe ou révision approuvée d'un contenu
     * en ligne. Ni une révision proposée ou rejetée, ni un brouillon ne la déplacent.
     */
    public function contentUpdatedAt(): \DateTimeImmutable
    {
        return $this->contentUpdatedAt;
    }

    public function isVisibleAt(\DateTimeImmutable $now): bool
    {
        return PublicationStatus::Published === $this->status
            && $this->publishedAt instanceof \DateTimeImmutable
            && $this->publishedAt <= $now;
    }

    /**
     * @return list<string>
     */
    public function formerSlugs(): array
    {
        return $this->formerSlugs;
    }

    /**
     * Remplace le contenu en ligne. Si l'étude de cas a déjà été publiée, son URL est
     * connue : l'ancien slug rejoint formerSlugs (redirection 308) et le
     * nouveau en sort. Le slug courant n'y figurant jamais, pas de doublon.
     */
    private function replaceLiveContent(CaseStudyContent $new): void
    {
        $old = $this->content->slug->value;
        $this->content = $new;
        if ($old === $new->slug->value || !$this->publishedAt instanceof \DateTimeImmutable) {
            return;
        }

        $kept = array_filter($this->formerSlugs, static fn(string $slug): bool => $slug !== $new->slug->value);
        $this->formerSlugs = [...$kept, $old];
    }

    /**
     * Tout événement qui change l'étude de cas (contenu, statut, révision) la date.
     */
    private function changed(CaseStudyEvent $event): void
    {
        $this->updatedAt = $event->occurredAt();
        $this->record($event);
    }

    private function touchLiveContent(\DateTimeImmutable $at): void
    {
        if (PublicationStatus::Published === $this->status) {
            $this->contentUpdatedAt = $at;
        }
    }

    private function assertVersion(int $expectedVersion): void
    {
        if ($expectedVersion !== $this->version) {
            throw StaleVersion::create();
        }
    }

    /**
     * @return PendingRevision<CaseStudyContent>
     */
    private function assertCanDecide(int $expectedVersion, Actor $actor): PendingRevision
    {
        $this->assertVersion($expectedVersion);
        RevisionRules::assertOwner($actor);

        return $this->pendingRevision ?? throw InvalidCaseStudy::because('revision', 'Aucune révision en attente.');
    }

    /**
     * @param list<PublicationStatus> $allowed
     */
    private function assertStatusIn(array $allowed): void
    {
        if (!\in_array($this->status, $allowed, true)) {
            throw InvalidCaseStudy::because('status', \sprintf('Action impossible : l\'étude de cas est « %s ».', $this->status->label()));
        }
    }

    /**
     * Un slug mal formé ne masque pas les autres violations : elles sont
     * calculées sans lui et réunies avec celle du slug.
     *
     * @param array<string, mixed> $changes
     *
     * @throws InvalidCaseStudy
     */
    private function contentWith(CaseStudyContent $base, array $changes, bool $forPublication, \DateTimeImmutable $at): CaseStudyContent
    {
        try {
            return $base->withChanges($changes);
        } catch (InvalidCaseStudy $slug) {
            $others = $base->withChanges(array_diff_key($changes, ['slug' => true]))->violations($forPublication, $at);

            throw InvalidCaseStudy::withViolations([...$slug->violations, ...$others]);
        }
    }

    private static function assertValid(CaseStudyContent $content, bool $forPublication, \DateTimeImmutable $at): void
    {
        $violations = $content->violations($forPublication, $at);
        if ([] !== $violations) {
            throw InvalidCaseStudy::withViolations($violations);
        }
    }
}
