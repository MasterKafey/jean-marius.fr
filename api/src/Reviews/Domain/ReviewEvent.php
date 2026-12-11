<?php

declare(strict_types=1);

namespace App\Reviews\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\AuditableEvent;

/**
 * Un seul type pour tous les événements d'un avis : ils ne diffèrent que par
 * l'action et la charge d'audit. La charge nomme l'auteur et la plateforme,
 * jamais le texte : le journal reste léger.
 */
final readonly class ReviewEvent implements AuditableEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        private string $action,
        private string $reviewId,
        private array $payload,
        private Actor $actor,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public static function created(Review $review, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('review.created', $review, [], $actor, $at);
    }

    /**
     * @param list<string> $fields champs modifiés, par ordre alphabétique
     */
    public static function edited(Review $review, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('review.edited', $review, ['fields' => $fields], $actor, $at);
    }

    public static function selected(Review $review, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('review.selected', $review, [], $actor, $at);
    }

    public static function unselected(Review $review, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('review.unselected', $review, [], $actor, $at);
    }

    public static function deleted(Review $review, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('review.deleted', $review, [], $actor, $at);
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
        return 'review';
    }

    #[\Override]
    public function auditSubjectId(): string
    {
        return $this->reviewId;
    }

    #[\Override]
    public function auditPayload(): array
    {
        return $this->payload;
    }

    /**
     * @param array<string, mixed> $extra
     */
    private static function of(string $action, Review $review, array $extra, Actor $actor, \DateTimeImmutable $at): self
    {
        $content = $review->content();

        return new self($action, $review->id(), ['author' => $content->author, 'source' => $content->source->value, ...$extra], $actor, $at);
    }
}
