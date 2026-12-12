<?php

declare(strict_types=1);

namespace App\Pages\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\RecordsEvents;
use App\Shared\Domain\Revision\EditOutcome;
use App\Shared\Domain\Revision\PendingRevision;
use App\Shared\Domain\Revision\RevisionRules;
use App\Shared\Domain\Revision\StaleVersion;

/**
 * Agrégat page fixe, identifiée par sa clé. Une page est toujours en ligne :
 * la modification de l'agent, ou de Jean s'il le demande, devient l'unique
 * révision en attente (RevisionRules). L'horloge est toujours passée en
 * paramètre ; la version est incrémentée par la persistance (verrou optimiste).
 */
final class Page
{
    use RecordsEvents;

    private int $version = 1;
    /** @var PendingRevision<PageContent>|null */
    private ?PendingRevision $pendingRevision = null;

    private function __construct(
        private readonly PageKey $key,
        private PageContent $content,
        private \DateTimeImmutable $updatedAt,
    ) {}

    /**
     * Page vide, créée par la migration ; aucun acteur, donc aucun événement.
     */
    public static function create(PageKey $key, \DateTimeImmutable $at): self
    {
        return new self($key, new PageContent(), $at);
    }

    /**
     * @param array<string, mixed> $changes clés de contenu uniquement (voir PageContent::withChanges)
     *
     * @throws StaleVersion vérifié avant tout
     * @throws InvalidPage  contenu invalide ou type de bloc inconnu
     */
    public function edit(array $changes, int $expectedVersion, Actor $actor, bool $asRevision, \DateTimeImmutable $at): EditOutcome
    {
        $this->assertVersion($expectedVersion);

        $toRevision = RevisionRules::routesToRevision(true, $asRevision, $actor, $this->pendingRevision);
        $new = RevisionRules::base($this->content, $this->pendingRevision, $toRevision)->withChanges($changes);
        $this->assertValid($new);

        $step = RevisionRules::edit($this->content, $this->pendingRevision, $new, $toRevision, $actor, $at);
        $this->pendingRevision = $step->pending;
        if (EditOutcome::Applied === $step->outcome) {
            $this->content = $step->live;
            $this->changed(PageEvent::edited($this, $step->changedFields, $actor, $at));
        }
        if (EditOutcome::RevisionSaved === $step->outcome) {
            $this->changed(PageEvent::revisionSaved($this, $step->changedFields, $actor, $at));
        }
        if ($step->withdrawn) {
            $this->changed(PageEvent::revisionWithdrawn($this, $actor, $at));
        }

        return $step->outcome;
    }

    /**
     * @throws StaleVersion vérifié avant tout : Jean valide la révision qu'il a vue
     * @throws Forbidden
     * @throws InvalidPage  aucune révision en attente, ou révision invalide
     */
    public function approveRevision(int $expectedVersion, Actor $actor, \DateTimeImmutable $at): void
    {
        $revision = $this->assertCanDecide($expectedVersion, $actor);
        $this->assertValid($revision->content);

        $fields = $this->content->changedFields($revision->content);
        $this->content = $revision->content;
        $this->pendingRevision = null;
        $this->changed(PageEvent::revisionApproved($this, $fields, $actor, $at));
    }

    /**
     * @throws StaleVersion vérifié avant tout
     * @throws Forbidden
     * @throws InvalidPage  aucune révision en attente
     */
    public function rejectRevision(int $expectedVersion, Actor $actor, \DateTimeImmutable $at): void
    {
        $revision = $this->assertCanDecide($expectedVersion, $actor);

        $this->pendingRevision = null;
        $this->changed(PageEvent::revisionRejected($this, $this->content->changedFields($revision->content), $actor, $at));
    }

    public function key(): PageKey
    {
        return $this->key;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function content(): PageContent
    {
        return $this->content;
    }

    /**
     * @return PendingRevision<PageContent>|null
     */
    public function pendingRevision(): ?PendingRevision
    {
        return $this->pendingRevision;
    }

    /**
     * Dernier changement de la page : contenu ou révision en attente.
     */
    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function changed(PageEvent $event): void
    {
        $this->updatedAt = $event->occurredAt();
        $this->record($event);
    }

    private function assertVersion(int $expectedVersion): void
    {
        if ($expectedVersion !== $this->version) {
            throw StaleVersion::create();
        }
    }

    /**
     * @return PendingRevision<PageContent>
     */
    private function assertCanDecide(int $expectedVersion, Actor $actor): PendingRevision
    {
        $this->assertVersion($expectedVersion);
        RevisionRules::assertOwner($actor);

        return $this->pendingRevision ?? throw InvalidPage::because('revision', 'Aucune révision en attente.');
    }

    private function assertValid(PageContent $content): void
    {
        $violations = $content->violations();
        if ([] !== $violations) {
            throw InvalidPage::withViolations($violations);
        }
    }
}
