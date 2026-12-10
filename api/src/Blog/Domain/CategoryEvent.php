<?php

declare(strict_types=1);

namespace App\Blog\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\AuditableEvent;

final readonly class CategoryEvent implements AuditableEvent
{
    private function __construct(
        private string $action,
        private string $categoryId,
        private string $slug,
        private string $name,
        private Actor $actor,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public static function created(Category $category, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('category.created', $category, $actor, $at);
    }

    public static function renamed(Category $category, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('category.renamed', $category, $actor, $at);
    }

    public static function deleted(Category $category, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('category.deleted', $category, $actor, $at);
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
        return 'category';
    }

    #[\Override]
    public function auditSubjectId(): string
    {
        return $this->categoryId;
    }

    #[\Override]
    public function auditPayload(): array
    {
        return ['slug' => $this->slug, 'name' => $this->name];
    }

    private static function of(string $action, Category $category, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self($action, $category->id(), $category->slug()->value, $category->name(), $actor, $at);
    }
}
