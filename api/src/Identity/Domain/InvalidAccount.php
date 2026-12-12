<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Shared\Domain\EmailAddress;

final class InvalidAccount extends \DomainException
{
    public static function invalidEmail(): self
    {
        return new self(EmailAddress::INVALID);
    }
}
