<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contact;

use App\Contact\Infrastructure\Http\PublicApi\ClientIp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class SubmitClientIpTest extends TestCase
{
    private const string REMOTE = '172.18.0.5';

    /**
     * @param array<string, string> $headers
     */
    private function request(array $headers): Request
    {
        $server = ['REMOTE_ADDR' => self::REMOTE];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return new Request(server: $server);
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string}>
     */
    public static function cases(): iterable
    {
        yield 'clé valide, IPv4' => ['s3cret', ['X-Contact-Proxy-Key' => 's3cret', 'X-Client-Ip' => '203.0.113.7'], '203.0.113.7'];
        yield 'clé valide, IPv6' => ['s3cret', ['X-Contact-Proxy-Key' => 's3cret', 'X-Client-Ip' => '2001:db8::1'], '2001:db8::1'];
        yield 'sans clé' => ['s3cret', ['X-Client-Ip' => '203.0.113.7'], self::REMOTE];
        yield 'mauvaise clé' => ['s3cret', ['X-Contact-Proxy-Key' => 's3cre', 'X-Client-Ip' => '203.0.113.7'], self::REMOTE];
        yield 'clé valide, IP absente' => ['s3cret', ['X-Contact-Proxy-Key' => 's3cret'], self::REMOTE];
        yield 'clé valide, IP invalide' => ['s3cret', ['X-Contact-Proxy-Key' => 's3cret', 'X-Client-Ip' => '203.0.113.7, 10.0.0.1'], self::REMOTE];
        yield 'secret vide, clé vide' => ['', ['X-Contact-Proxy-Key' => '', 'X-Client-Ip' => '203.0.113.7'], self::REMOTE];
        yield 'secret vide, sans clé' => ['', ['X-Client-Ip' => '203.0.113.7'], self::REMOTE];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('cases')]
    public function testClientIpIsTrustedOnlyWithTheProxyKey(string $secret, array $headers, string $expected): void
    {
        self::assertSame($expected, new ClientIp($secret)->of($this->request($headers)));
    }
}
