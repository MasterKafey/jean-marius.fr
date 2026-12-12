<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contact;

use App\Contact\Infrastructure\Http\PublicApi\FormToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class SubmitFormTokenTest extends TestCase
{
    private MockClock $clock;
    private FormToken $tokens;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-10 12:00:00', 'UTC');
        $this->tokens = new FormToken('secret-de-test', $this->clock);
    }

    public function testTokenIsIssuedAtDotBase64UrlHmac(): void
    {
        $token = $this->tokens->issue();

        $issuedAt = $this->clock->now()->getTimestamp();
        $signature = rtrim(strtr(base64_encode(hash_hmac('sha256', 'contact-form-token|' . $issuedAt, 'secret-de-test', true)), '+/', '-_'), '=');
        self::assertSame($issuedAt . '.' . $signature, $token);
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function ages(): iterable
    {
        yield 'à l\'instant' => [0, false];
        yield '2 s' => [2, false];
        yield '3 s' => [3, true];
        yield '1 h' => [3600, true];
        yield '2 h pile' => [7200, true];
        yield '2 h 1 s' => [7201, false];
        yield '2 h 1 min' => [7260, false];
    }

    #[DataProvider('ages')]
    public function testTokenIsAcceptedFromThreeSecondsToTwoHours(int $age, bool $accepted): void
    {
        $token = $this->tokens->issue();
        $this->clock->sleep($age);

        self::assertSame($accepted, $this->tokens->isValid($token));
    }

    public function testTokenFromTheFutureIsRefused(): void
    {
        $this->clock->sleep(60);
        $token = $this->tokens->issue();
        $this->clock->sleep(-30);

        self::assertFalse($this->tokens->isValid($token));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forgeries(): iterable
    {
        $now = new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'))->getTimestamp();
        $sign = static fn(string $secret, int $at): string => rtrim(strtr(base64_encode(hash_hmac('sha256', 'contact-form-token|' . $at, $secret, true)), '+/', '-_'), '=');

        yield 'vide' => [''];
        yield 'sans signature' => [(string) ($now - 10)];
        yield 'mal formé' => ['abc.def'];
        yield 'autre secret' => [($now - 10) . '.' . $sign('autre', $now - 10)];
        yield 'horodatage changé' => [($now - 20) . '.' . $sign('secret-de-test', $now - 10)];
        yield 'zéros en tête' => ['0' . ($now - 10) . '.' . $sign('secret-de-test', $now - 10)];
        yield 'espace en fin' => [($now - 10) . '.' . $sign('secret-de-test', $now - 10) . ' '];
        yield 'signature non base64url' => [($now - 10) . '.' . str_repeat('+', 43)];
    }

    #[DataProvider('forgeries')]
    public function testMalformedOrForgedTokenIsRefused(string $token): void
    {
        self::assertFalse($this->tokens->isValid($token));
    }

    public function testGenuineTokenFromForgeriesProviderIsAccepted(): void
    {
        $at = $this->clock->now()->getTimestamp() - 10;
        $signature = rtrim(strtr(base64_encode(hash_hmac('sha256', 'contact-form-token|' . $at, 'secret-de-test', true)), '+/', '-_'), '=');

        self::assertTrue($this->tokens->isValid($at . '.' . $signature));
    }
}
