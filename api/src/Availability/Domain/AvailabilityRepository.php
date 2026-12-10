<?php

declare(strict_types=1);

namespace App\Availability\Domain;

interface AvailabilityRepository
{
    public function get(): Availability;

    public function save(Availability $availability): void;
}
