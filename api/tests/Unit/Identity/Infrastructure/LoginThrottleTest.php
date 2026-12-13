<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Infrastructure\Http\LoginThrottle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class LoginThrottleTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function ipKeys(): iterable
    {
        yield 'IPv4 telle quelle' => ['203.0.113.7', '203.0.113.7'];
        yield 'IPv6 complète, réduite à son /64' => ['2001:db8:1:2:3:4:5:6', '2001:db8:1:2::/64'];
        yield 'IPv6 abrégée et en majuscules' => ['2001:DB8:1:2::ABCD', '2001:db8:1:2::/64'];
        yield 'IPv6 sans interface' => ['2001:db8::', '2001:db8::/64'];
        yield 'IPv4 encapsulée dans une IPv6' => ['::ffff:203.0.113.7', '203.0.113.7'];
        yield 'IP inconnue' => [null, 'unknown-ip'];
        yield 'valeur qui n\'est pas une IP' => ['not-an-ip', 'not-an-ip'];
    }

    #[DataProvider('ipKeys')]
    public function testIpKey(?string $ip, string $expected): void
    {
        self::assertSame($expected, LoginThrottle::ipKey($ip));
    }

    public function testTheIpLimitIsCheckedBeforeTheAccountLimit(): void
    {
        $throttle = $this->throttle(accountLimit: 5, ipLimit: 2);

        self::assertTrue($throttle->consume('203.0.113.7', 'a@example.test')->isAccepted());
        self::assertTrue($throttle->consume('203.0.113.7', 'b@example.test')->isAccepted());
        $third = $throttle->consume('203.0.113.7', 'c@example.test');

        self::assertFalse($third->isAccepted());
        self::assertSame(2, $third->getLimit(), 'the rejection comes from the IP limiter');
        self::assertTrue($throttle->consume('203.0.113.8', 'c@example.test')->isAccepted());
    }

    public function testTheAccountLimitAppliesPerIpAndEmail(): void
    {
        $throttle = $this->throttle(accountLimit: 1, ipLimit: 10);

        self::assertTrue($throttle->consume('203.0.113.7', 'A@example.test ')->isAccepted());
        $second = $throttle->consume('203.0.113.7', 'a@example.test');

        self::assertFalse($second->isAccepted());
        self::assertSame(1, $second->getLimit(), 'the rejection comes from the account limiter');
        self::assertTrue($throttle->consume('203.0.113.8', 'a@example.test')->isAccepted());
    }

    public function testResetClearsBothLimits(): void
    {
        $throttle = $this->throttle(accountLimit: 1, ipLimit: 1);
        $throttle->consume('203.0.113.7', 'a@example.test');

        $throttle->reset('203.0.113.7', 'A@example.test');

        self::assertTrue($throttle->consume('203.0.113.7', 'a@example.test')->isAccepted());
    }

    public function testResetClearsTheIpLimitOfTheWholeSlash64(): void
    {
        $throttle = $this->throttle(accountLimit: 5, ipLimit: 1);
        $throttle->consume('2001:db8::1', 'a@example.test');
        self::assertFalse($throttle->consume('2001:db8::2', 'b@example.test')->isAccepted());

        $throttle->reset('2001:db8::3', 'c@example.test');

        self::assertTrue($throttle->consume('2001:db8::4', 'd@example.test')->isAccepted());
    }

    private function throttle(int $accountLimit, int $ipLimit): LoginThrottle
    {
        $storage = new InMemoryStorage();

        return new LoginThrottle(
            new RateLimiterFactory(['id' => 'login', 'policy' => 'sliding_window', 'limit' => $accountLimit, 'interval' => '1 minute'], $storage),
            new RateLimiterFactory(['id' => 'login_ip', 'policy' => 'sliding_window', 'limit' => $ipLimit, 'interval' => '15 minutes'], $storage),
        );
    }
}
