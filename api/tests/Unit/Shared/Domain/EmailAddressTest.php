<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmailAddressTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function emails(): iterable
    {
        yield 'simple' => ['claire@example.com', true];
        yield 'unicode' => ['élodie@example.com', true];
        yield '180 octets' => [str_repeat('a', 64) . '@' . str_repeat('b', 60) . '.' . str_repeat('c', 49) . '.test', true];
        yield '181 octets' => [str_repeat('a', 64) . '@' . str_repeat('b', 61) . '.' . str_repeat('c', 49) . '.test', false];
        yield 'sans arobase' => ['claire.example.com', false];
        yield 'vide' => ['', false];
    }

    #[DataProvider('emails')]
    public function testIsValid(string $email, bool $valid): void
    {
        self::assertSame($valid, EmailAddress::isValid($email));
    }
}
