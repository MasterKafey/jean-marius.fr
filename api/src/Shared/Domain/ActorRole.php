<?php

declare(strict_types=1);

namespace App\Shared\Domain;

enum ActorRole: string
{
    case Owner = 'owner';
    case Agent = 'agent';
}
