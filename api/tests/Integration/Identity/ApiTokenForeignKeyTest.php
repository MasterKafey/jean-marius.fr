<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ApiTokenForeignKeyTest extends KernelTestCase
{
    public function testTokenCannotReferenceMissingAccount(): void
    {
        self::bootKernel();

        $this->expectException(ForeignKeyConstraintViolationException::class);

        self::getContainer()->get(Connection::class)->insert('api_tokens', [
            'id' => '0194f5a0-0000-7000-8000-0000000000aa',
            'account_id' => '0194f5a0-0000-7000-8000-0000000000bb',
            'kind' => 'personal',
            'name' => 'orphan',
            'token_hash' => str_repeat('a', 64),
            'created_at' => '2026-12-10 12:00:00+00',
        ]);
    }
}
