<?php

declare(strict_types=1);

namespace App\Identity\Domain;

enum ApiTokenKind: string
{
    case Session = 'session';
    case Personal = 'personal';
}
