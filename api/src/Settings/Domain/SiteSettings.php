<?php

declare(strict_types=1);

namespace App\Settings\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\RecordsEvents;

final class SiteSettings
{
    use RecordsEvents;

    public const string ID = 'site';

    /** Identifiant de la ligne unique, lu par le mapping de persistance. */
    private string $id = self::ID;

    private function __construct(
        private bool $agentCanPublish,
        private \DateTimeImmutable $updatedAt,
    ) {}

    public static function initial(\DateTimeImmutable $now): self
    {
        return new self(false, $now);
    }

    /**
     * @throws Forbidden
     */
    public function change(bool $agentCanPublish, Actor $actor, \DateTimeImmutable $at): void
    {
        if (ActorRole::Owner !== $actor->role) {
            throw Forbidden::ownerOnly();
        }
        if ($agentCanPublish === $this->agentCanPublish) {
            return;
        }

        $this->agentCanPublish = $agentCanPublish;
        $this->updatedAt = $at;

        $this->record(new SiteSettingsChanged($actor, $agentCanPublish, $at));
    }

    public function agentCanPublish(): bool
    {
        return $this->agentCanPublish;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
