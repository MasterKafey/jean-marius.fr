<?php

declare(strict_types=1);

namespace App\Tests\Api;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\MockClock;

/**
 * Appels à l'API publique, à un instant réglé (heure de Paris). À utiliser
 * avec AdminBlogApi, qui fournit le client.
 */
trait PublicRequests
{
    /**
     * Le noyau n'est pas réamorcé, pour garder l'horloge réglée ; la mémoire
     * de l'ORM est vidée pour relire la base.
     */
    private function publicGet(string $path, ?string $parisNow = null): void
    {
        $this->client->disableReboot();
        if (null !== $parisNow) {
            $clock = self::getContainer()->get(MockClock::class);
            self::assertInstanceOf(MockClock::class, $clock);
            $clock->modify('@' . new \DateTimeImmutable($parisNow, new \DateTimeZone('Europe/Paris'))->getTimestamp());
        }
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->client->request('GET', $path);
    }

    /**
     * @return array<mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function rawContentWithoutUpdatedAt(): string
    {
        return (string) preg_replace('/,"updatedAt":"[^"]*"/', '', $this->rawContent());
    }

    private function rawContent(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    private function assertNoStore(): void
    {
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }
}
