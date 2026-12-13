<?php

declare(strict_types=1);

namespace App\Tests\Api;

use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthTest extends WebTestCase
{
    public function testHealthReturnsOkWhenTheDatabaseAnswers(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/health');

        self::assertResponseStatusCodeSame(200);
        self::assertJsonStringEqualsJsonString('{"status":"ok"}', (string) $client->getResponse()->getContent());
    }

    public function testHealthIsDegradedWithoutDetailWhenTheDatabaseIsUnreachable(): void
    {
        $client = self::createClient();
        // Connexion réelle vers un port fermé : la première requête lève une exception DBAL.
        $unreachable = DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'nobody',
            'password' => 'nothing',
            'dbname' => 'none',
            'serverVersion' => '17',
        ]);
        $client->getContainer()->set('doctrine.dbal.default_connection', $unreachable);

        $client->request('GET', '/api/health');

        self::assertResponseStatusCodeSame(503);
        self::assertJsonStringEqualsJsonString('{"status":"degraded"}', (string) $client->getResponse()->getContent());
    }
}
