<?php

declare(strict_types=1);

namespace App\Availability\Domain;

enum AvailabilityStatus: string
{
    case Available = 'available';
    case AvailableFrom = 'available_from';
    case OnMission = 'on_mission';
}
