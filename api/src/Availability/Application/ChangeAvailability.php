<?php

declare(strict_types=1);

namespace App\Availability\Application;

use App\Availability\Domain\AvailabilityStatus;
use App\Shared\Domain\Actor;

final readonly class ChangeAvailability
{
    /**
     * @param string|null $availableFrom date au format 'Y-m-d' (déjà validé par l'appelant)
     */
    public function __construct(
        public AvailabilityStatus $status,
        public ?string $availableFrom,
        public ?string $message,
        public Actor $actor,
    ) {}
}
