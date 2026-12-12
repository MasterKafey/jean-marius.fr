<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contact;

use App\Contact\Domain\MessageFingerprint;
use PHPUnit\Framework\TestCase;

final class MessageFingerprintTest extends TestCase
{
    public function testFingerprintIsSha256OfNormalisedMessage(): void
    {
        self::assertSame(hash('sha256', 'bonjour jean'), MessageFingerprint::of('bonjour jean'));
        self::assertSame(hash('sha256', 'bonjour jean'), MessageFingerprint::of(' Bonjour  JEAN '));
    }

    public function testCaseAndSpacesDoNotChangeTheFingerprint(): void
    {
        self::assertSame(MessageFingerprint::of('bonjour jean'), MessageFingerprint::of("  Bonjour\n\nJEAN "));
        self::assertSame(MessageFingerprint::of('bonjour jean'), MessageFingerprint::of("bonjour\t \r\njean"));
        self::assertSame(MessageFingerprint::of('élan à paris'), MessageFingerprint::of('ÉLAN À PARIS'));
    }

    public function testDifferentWordsGiveDifferentFingerprints(): void
    {
        self::assertNotSame(MessageFingerprint::of('bonjour jean'), MessageFingerprint::of('bonjourjean'));
        self::assertNotSame(MessageFingerprint::of('bonjour jean'), MessageFingerprint::of('bonjour jeanne'));
    }
}
