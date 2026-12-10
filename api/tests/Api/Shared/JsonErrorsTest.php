<?php

declare(strict_types=1);

namespace App\Tests\Api\Shared;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class JsonErrorsTest extends WebTestCase
{
    public function testUnknownApiRouteReturnsJson404(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/nope');

        self::assertResponseStatusCodeSame(404);
        self::assertJsonStringEqualsJsonString('{"error":"not_found"}', (string) $client->getResponse()->getContent());
    }

    public function testWrongMethodReturnsJson405(): void
    {
        $client = self::createClient();

        $client->request('DELETE', '/api/health');

        self::assertResponseStatusCodeSame(405);
        self::assertJsonStringEqualsJsonString('{"error":"method_not_allowed"}', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('GET', (string) $client->getResponse()->headers->get('Allow'));
    }

    public function testNonApiRouteIsUntouched(): void
    {
        $client = self::createClient();

        // Sans le gestionnaire d'erreurs par défaut, l'exception remonte telle
        // quelle : l'écouteur JSON n'a rien converti hors de /api/*.
        $client->catchExceptions(false);

        $this->expectException(NotFoundHttpException::class);

        $client->request('GET', '/nope');
    }
}
