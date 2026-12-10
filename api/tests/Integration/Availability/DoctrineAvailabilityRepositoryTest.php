<?php

declare(strict_types=1);

namespace App\Tests\Integration\Availability;

use App\Availability\Domain\AvailabilityRepository;
use App\Availability\Domain\AvailabilityStatus;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineAvailabilityRepositoryTest extends KernelTestCase
{
    public function testGetReturnsSeededSiteRow(): void
    {
        self::bootKernel();

        $availability = $this->repository()->get();

        self::assertSame(AvailabilityStatus::Available, $availability->status());
        self::assertNull($availability->availableFrom());
        self::assertNull($availability->message());
    }

    public function testSaveThenGetRoundtrip(): void
    {
        self::bootKernel();
        $now = new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'));
        $availability = $this->repository()->get();
        $availability->change(AvailabilityStatus::OnMission, null, 'Mission chez un client', $this->actor(), $now);
        $this->repository()->save($availability);
        $this->entityManager()->clear();

        $reloaded = $this->repository()->get();

        self::assertSame(AvailabilityStatus::OnMission, $reloaded->status());
        self::assertSame('Mission chez un client', $reloaded->message());
        self::assertSame($now->getTimestamp(), $reloaded->updatedAt()->getTimestamp());
    }

    public function testAvailableFromRoundtripsAtParisMidnight(): void
    {
        self::bootKernel();
        $now = new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'));
        $availability = $this->repository()->get();
        $availability->change(AvailabilityStatus::AvailableFrom, new \DateTimeImmutable('2027-01-05'), null, $this->actor(), $now);
        $this->repository()->save($availability);
        $this->entityManager()->clear();

        $from = $this->repository()->get()->availableFrom();

        self::assertInstanceOf(\DateTimeImmutable::class, $from);
        self::assertSame('2027-01-05 00:00:00', $from->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d H:i:s'));
    }

    public function testGetThrowsWhenRowIsMissing(): void
    {
        self::bootKernel();
        $this->entityManager()->getConnection()->executeStatement('DELETE FROM availability');

        $this->expectException(\LogicException::class);

        $this->repository()->get();
    }

    private function repository(): AvailabilityRepository
    {
        return self::getContainer()->get(AvailabilityRepository::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function actor(): Actor
    {
        return new Actor('account-1', ActorRole::Owner);
    }
}
