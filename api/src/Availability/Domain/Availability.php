<?php

declare(strict_types=1);

namespace App\Availability\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\RecordsEvents;
use Doctrine\ORM\EntityManagerInterface;

final class Availability
{
    use RecordsEvents;

    public static function persistWith(EntityManagerInterface $entityManager, self $availability): void
    {
        $entityManager->persist($availability);
    }

    public const string ID = 'site';

    private const string TIMEZONE = 'Europe/Paris';
    private const int MESSAGE_MAX_LENGTH = 140;

    /** Identifiant de la ligne unique, lu par le mapping de persistance. */
    private string $id = self::ID;

    private function __construct(
        private AvailabilityStatus $status,
        private ?\DateTimeImmutable $availableFrom,
        private ?string $message,
        private \DateTimeImmutable $updatedAt,
    ) {}

    public static function initial(\DateTimeImmutable $now): self
    {
        return new self(AvailabilityStatus::Available, null, null, $now);
    }

    public function change(
        AvailabilityStatus $status,
        ?\DateTimeImmutable $availableFrom,
        ?string $message,
        Actor $actor,
        \DateTimeImmutable $now,
    ): void {
        $from = $this->validatedDate($status, $availableFrom, $now);
        $message = $this->validatedMessage($message);

        $this->status = $status;
        $this->availableFrom = $from;
        $this->message = $message;
        $this->updatedAt = $now;

        $this->record(new AvailabilityChanged($actor, $status, $from, $message, $now));
    }

    public function effectiveStatus(\DateTimeImmutable $now): AvailabilityStatus
    {
        if (AvailabilityStatus::AvailableFrom === $this->status
            && $this->availableFrom instanceof \DateTimeImmutable
            && $this->availableFrom <= $this->parisMidnight($now)) {
            return AvailabilityStatus::Available;
        }

        return $this->status;
    }

    public function status(): AvailabilityStatus
    {
        return $this->status;
    }

    public function availableFrom(): ?\DateTimeImmutable
    {
        return $this->availableFrom;
    }

    public function message(): ?string
    {
        return $this->message;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function validatedDate(
        AvailabilityStatus $status,
        ?\DateTimeImmutable $availableFrom,
        \DateTimeImmutable $now,
    ): ?\DateTimeImmutable {
        if (AvailabilityStatus::AvailableFrom !== $status) {
            if ($availableFrom instanceof \DateTimeImmutable) {
                throw InvalidAvailability::dateNotAllowed();
            }

            return null;
        }

        if (!$availableFrom instanceof \DateTimeImmutable) {
            throw InvalidAvailability::missingDate();
        }

        $date = new \DateTimeImmutable($availableFrom->format('Y-m-d'), new \DateTimeZone(self::TIMEZONE));
        if ($date <= $this->parisMidnight($now)) {
            throw InvalidAvailability::dateNotInFuture();
        }

        return $date;
    }

    private function validatedMessage(?string $message): ?string
    {
        $message = null === $message ? '' : (preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $message) ?? '');
        if ('' === $message) {
            return null;
        }
        if (mb_strlen($message) > self::MESSAGE_MAX_LENGTH) {
            throw InvalidAvailability::messageTooLong();
        }

        return $message;
    }

    private function parisMidnight(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->setTimezone(new \DateTimeZone(self::TIMEZONE))->setTime(0, 0);
    }
}
