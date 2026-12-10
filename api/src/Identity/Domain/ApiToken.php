<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Shared\Domain\UuidV7;

/**
 * Jeton d'accès à l'API. Seule l'empreinte SHA-256 du jeton en clair est
 * conservée : la valeur en clair n'est rendue qu'une fois, à l'émission.
 */
final class ApiToken
{
    private const string PREFIX = 'jm_';
    private const int RANDOM_BYTES = 32;
    private const string SESSION_LIFETIME = '+12 hours';
    private const int NAME_MAX_LENGTH = 100;

    private ?\DateTimeImmutable $revokedAt = null;

    private function __construct(
        private readonly string $id,
        private readonly string $accountId,
        private readonly ApiTokenKind $kind,
        private readonly string $name,
        private readonly string $tokenHash,
        private readonly \DateTimeImmutable $createdAt,
        private readonly ?\DateTimeImmutable $expiresAt,
    ) {}

    /**
     * @return array{0: self, 1: string} le jeton et sa valeur en clair, à ne jamais persister ni journaliser
     */
    public static function issue(string $accountId, ApiTokenKind $kind, string $name, \DateTimeImmutable $now): array
    {
        $plain = self::PREFIX . rtrim(strtr(base64_encode(random_bytes(self::RANDOM_BYTES)), '+/', '-_'), '=');

        $token = new self(
            UuidV7::generate($now),
            $accountId,
            $kind,
            self::validatedName($name),
            self::hashOf($plain),
            $now,
            ApiTokenKind::Session === $kind ? $now->modify(self::SESSION_LIFETIME) : null,
        );

        return [$token, $plain];
    }

    public static function hashOf(#[\SensitiveParameter] string $plain): string
    {
        return hash('sha256', $plain);
    }

    public function isUsable(\DateTimeImmutable $now): bool
    {
        if ($this->revokedAt instanceof \DateTimeImmutable) {
            return false;
        }

        return !$this->expiresAt instanceof \DateTimeImmutable || $now < $this->expiresAt;
    }

    public function revoke(\DateTimeImmutable $now): void
    {
        $this->revokedAt ??= $now;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function accountId(): string
    {
        return $this->accountId;
    }

    public function kind(): ApiTokenKind
    {
        return $this->kind;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function tokenHash(): string
    {
        return $this->tokenHash;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function expiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function revokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    private static function validatedName(string $name): string
    {
        $name = trim($name);
        if ('' === $name) {
            throw InvalidApiToken::blankName();
        }
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw InvalidApiToken::nameTooLong(self::NAME_MAX_LENGTH);
        }

        return $name;
    }
}
