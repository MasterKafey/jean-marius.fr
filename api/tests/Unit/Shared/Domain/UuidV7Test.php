<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\UuidV7;
use PHPUnit\Framework\TestCase;

final class UuidV7Test extends TestCase
{
    public function testGeneratesRfc9562Version7Uuid(): void
    {
        $uuid = UuidV7::generate(new \DateTimeImmutable('2026-12-10 12:00:00.123', new \DateTimeZone('UTC')));

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
    }

    public function testTimestampPrefixEncodesUnixMilliseconds(): void
    {
        $now = new \DateTimeImmutable('2026-12-10 12:00:00.123', new \DateTimeZone('Europe/Paris'));
        $expected = str_pad(dechex((int) $now->format('Uv')), 12, '0', \STR_PAD_LEFT);

        $uuid = UuidV7::generate($now);

        self::assertSame($expected, str_replace('-', '', substr($uuid, 0, 13)));
    }

    public function testUuidsAreUniqueAndUseTheWholeVariantRange(): void
    {
        $now = new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'));
        $uuids = [];
        $variants = [];
        for ($i = 0; $i < 200; ++$i) {
            $uuid = UuidV7::generate($now);
            $uuids[$uuid] = true;
            $variants[$uuid[19]] = true;
        }

        self::assertCount(200, $uuids);
        ksort($variants);
        self::assertSame(['8', '9', 'a', 'b'], array_map(strval(...), array_keys($variants)));
    }
}
