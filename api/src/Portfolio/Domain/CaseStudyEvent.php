<?php

declare(strict_types=1);

namespace App\Portfolio\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\AuditableEvent;

/**
 * Un seul type pour tous les événements d'une étude de cas : ils ne diffèrent que
 * par l'action et la charge d'audit. Un constructeur nommé par action. La
 * charge ne contient jamais le corps de l'étude de cas : le journal reste léger.
 */
final readonly class CaseStudyEvent implements AuditableEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        private string $action,
        private string $caseStudyId,
        private array $payload,
        private Actor $actor,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public static function created(CaseStudy $caseStudy, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('case_study.created', $caseStudy, null, $actor, $at);
    }

    public static function submittedForReview(CaseStudy $caseStudy, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('case_study.submitted_for_review', $caseStudy, null, $actor, $at);
    }

    public static function sentBackToDraft(CaseStudy $caseStudy, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('case_study.sent_back_to_draft', $caseStudy, null, $actor, $at);
    }

    public static function published(CaseStudy $caseStudy, \DateTimeImmutable $publishedAt, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('case_study.published', $caseStudy, $publishedAt, $actor, $at);
    }

    public static function unpublished(CaseStudy $caseStudy, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('case_study.unpublished', $caseStudy, null, $actor, $at);
    }

    public static function deleted(CaseStudy $caseStudy, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('case_study.deleted', $caseStudy, null, $actor, $at);
    }

    /**
     * @param list<string> $fields
     */
    public static function edited(CaseStudy $caseStudy, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('case_study.edited', $caseStudy->id(), ['fields' => $fields, 'slug' => $caseStudy->content()->slug->value], $actor, $at);
    }

    /**
     * @param list<string> $fields champs de la révision qui diffèrent du contenu en ligne
     */
    public static function revisionSaved(CaseStudy $caseStudy, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('case_study.revision_saved', $caseStudy->id(), ['fields' => $fields, 'authorRole' => $actor->role->value], $actor, $at);
    }

    /**
     * @param list<string> $fields
     */
    public static function revisionApproved(CaseStudy $caseStudy, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('case_study.revision_approved', $caseStudy->id(), ['fields' => $fields], $actor, $at);
    }

    /**
     * @param list<string> $fields
     */
    public static function revisionRejected(CaseStudy $caseStudy, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('case_study.revision_rejected', $caseStudy->id(), ['fields' => $fields], $actor, $at);
    }

    /**
     * La révision en attente rejoint le contenu en ligne : elle est retirée.
     */
    public static function revisionWithdrawn(CaseStudy $caseStudy, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('case_study.revision_withdrawn', $caseStudy->id(), ['authorRole' => $actor->role->value], $actor, $at);
    }

    #[\Override]
    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    #[\Override]
    public function actor(): Actor
    {
        return $this->actor;
    }

    #[\Override]
    public function auditAction(): string
    {
        return $this->action;
    }

    #[\Override]
    public function auditSubjectType(): string
    {
        return 'case_study';
    }

    #[\Override]
    public function auditSubjectId(): string
    {
        return $this->caseStudyId;
    }

    #[\Override]
    public function auditPayload(): array
    {
        return $this->payload;
    }

    private static function of(string $action, CaseStudy $caseStudy, ?\DateTimeImmutable $publishedAt, Actor $actor, \DateTimeImmutable $at): self
    {
        $content = $caseStudy->content();
        $payload = ['slug' => $content->slug->value, 'title' => $content->title];
        if ($publishedAt instanceof \DateTimeImmutable) {
            $payload['publishedAt'] = $publishedAt->format(\DATE_ATOM);
        }

        return new self($action, $caseStudy->id(), $payload, $actor, $at);
    }
}
