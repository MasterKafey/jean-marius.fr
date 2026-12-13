<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\EmailAddress;
use App\Shared\Domain\UuidV7;

final class Account
{
    private function __construct(
        private readonly string $id,
        private readonly string $email,
        private string $passwordHash,
        private readonly ActorRole $role,
        private readonly \DateTimeImmutable $createdAt,
    ) {}

    /**
     * @param string $passwordHash empreinte produite par le hacheur de mots de passe, jamais le mot de passe en clair
     */
    public static function register(string $email, string $passwordHash, ActorRole $role, \DateTimeImmutable $now): self
    {
        $email = self::normalizeEmail($email);
        if (!EmailAddress::isValid($email)) {
            throw InvalidAccount::invalidEmail();
        }

        return new self(UuidV7::generate($now), $email, $passwordHash, $role, $now);
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Remplace l'empreinte par une autre du même mot de passe, calculée avec
     * les paramètres actuels du hacheur (rehachage à la connexion).
     */
    public function rehashPassword(string $passwordHash): void
    {
        $this->passwordHash = $passwordHash;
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
