<?php

declare(strict_types=1);

namespace App\Tests\Api\Availability;

use App\Availability\Domain\AvailabilityRepository;
use App\Availability\Domain\AvailabilityStatus;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;

final class GetAvailabilityTest extends WebTestCase
{
    public function testGetAvailabilityReturnsView(): void
    {
        $client = self::createClient();
        $clock = self::getContainer()->get(MockClock::class);
        self::assertInstanceOf(MockClock::class, $clock);
        $repository = self::getContainer()->get(AvailabilityRepository::class);

        $clock->modify('2026-12-01 10:00:00');
        $availability = $repository->get();
        $availability->change(
            AvailabilityStatus::AvailableFrom,
            new \DateTimeImmutable('2026-12-10'),
            'Dispo bientot',
            new Actor('account-1', ActorRole::Owner),
            $clock->now(),
        );
        $repository->save($availability);

        $clock->modify('2026-12-11 09:00:00');
        $client->request('GET', '/api/availability');

        self::assertResponseStatusCodeSame(200);
        $response = $client->getResponse();
        $cacheControl = (string) $response->headers->get('Cache-Control');
        self::assertStringContainsString('public', $cacheControl);
        self::assertStringContainsString('max-age=60', $cacheControl);
        $data = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertSame(['status', 'effectiveStatus', 'availableFrom', 'message', 'updatedAt'], array_keys($data));
        self::assertSame('available_from', $data['status']);
        self::assertSame('available', $data['effectiveStatus']);
        self::assertSame('2026-12-10', $data['availableFrom']);
        self::assertSame('Dispo bientot', $data['message']);
        self::assertSame('2026-12-01T10:00:00+00:00', $data['updatedAt']);
    }

    public function testSeededRowIsServedOnFreshDatabase(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/availability');

        self::assertResponseStatusCodeSame(200);
        $data = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertSame('available', $data['status']);
        self::assertNull($data['availableFrom']);
        self::assertNull($data['message']);
    }
}
