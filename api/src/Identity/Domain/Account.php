<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\UuidV7;

final readonly class Account
{
    private const int EMAIL_MAX_LENGTH = 180;

    private function __construct(
        private string $id,
        private string $email,
        private string $passwordHash,
        private ActorRole $role,
        private \DateTimeImmutable $createdAt,
    ) {}

    /**
     * @param string $passwordHash empreinte produite par le hacheur de mots de passe, jamais le mot de passe en clair
     */
    public static function register(string $email, string $passwordHash, ActorRole $role, \DateTimeImmutable $now): self
    {
        $email = self::normalizeEmail($email);
        if (\strlen($email) > self::EMAIL_MAX_LENGTH || false === filter_var($email, \FILTER_VALIDATE_EMAIL, \FILTER_FLAG_EMAIL_UNICODE)) {
            throw InvalidAccount::invalidEmail();
        }

        return new self(UuidV7::generate($now), $email, $passwordHash, $role, $now);
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function actor(): Actor
    {
        return new Actor($this->id, $this->role);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    public function role(): ActorRole
    {
        return $this->role;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
