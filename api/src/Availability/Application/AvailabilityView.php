<?php

declare(strict_types=1);

namespace App\Availability\Application;

use App\Availability\Domain\Availability;

final readonly class AvailabilityView
{
    public function __construct(
        public string $status,
        public string $effectiveStatus,
        public ?string $availableFrom,
        public ?string $message,
        public string $updatedAt,
    ) {}

    public static function from(Availability $availability, \DateTimeImmutable $now): self
    {
        return new self(
            $availability->status()->value,
            $availability->effectiveStatus($now)->value,
            $availability->availableFrom()?->format('Y-m-d'),
            $availability->message(),
            $availability->updatedAt()->format(\DATE_ATOM),
        );
    }
}
