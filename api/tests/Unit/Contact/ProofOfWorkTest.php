<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contact;

use App\Contact\Infrastructure\Http\PublicApi\ProofOfWork;
use App\Tests\Support\AltchaSolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Contracts\Cache\CacheInterface;

final class ProofOfWorkTest extends TestCase
{
    private const string SECRET = 'secret-de-test';

    private MockClock $clock;
    private ArrayAdapter $consumed;
    private ProofOfWork $proofs;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-10 12:00:00', 'UTC');
        $this->consumed = new ArrayAdapter(clock: $this->clock);
        $this->proofs = new ProofOfWork(self::SECRET, $this->clock, $this->consumed, 200);
    }

    private function key(): string
    {
        return hash_hmac('sha256', 'contact-altcha', self::SECRET);
    }

    private function solved(): string
    {
        return AltchaSolver::solve($this->proofs->challenge());
    }

    /**
     * Charge utile signée avec la clé dérivée, comme un défi émis par l'API.
     *
     * @param array<string, mixed> $overrides
     */
    private function signed(string $salt, int $number, array $overrides = []): string
    {
        $challenge = hash('sha256', $salt . $number);

        return AltchaSolver::payload([
            'algorithm' => 'SHA-256',
            'challenge' => $challenge,
            'number' => $number,
            'salt' => $salt,
            'signature' => hash_hmac('sha256', $challenge, $this->key()),
            ...$overrides,
        ]);
    }

    public function testChallengeIsSignedWithKeyDerivedFromSecret(): void
    {
        $challenge = $this->proofs->challenge();

        self::assertSame(['algorithm', 'challenge', 'maxnumber', 'salt', 'signature'], array_keys($challenge));
        self::assertSame('SHA-256', $challenge['algorithm']);
        self::assertSame(200, $challenge['maxnumber']);
        $expires = $this->clock->now()->getTimestamp() + 20 * 60;
        self::assertMatchesRegularExpression('/^[0-9a-f]{24}\?expires=' . $expires . '&$/D', $challenge['salt']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $challenge['challenge']);
        self::assertSame(hash_hmac('sha256', $challenge['challenge'], $this->key()), $challenge['signature']);
        self::assertNotSame(hash_hmac('sha256', $challenge['challenge'], self::SECRET), $challenge['signature']);
    }

    public function testChallengeHasSolutionWithinMaxNumber(): void
    {
        for ($i = 0; $i < 20; ++$i) {
            $challenge = $this->proofs->challenge();
            $number = AltchaSolver::decode(AltchaSolver::solve($challenge))['number'];
            self::assertIsInt($number);
            self::assertLessThanOrEqual(200, $number);
        }
    }

    public function testSolvedChallengeIsValid(): void
    {
        self::assertTrue($this->proofs->verify($this->solved()));
    }

    public function testSolutionIsValidUpToTwentyMinutes(): void
    {
        $payload = $this->solved();
        $this->clock->sleep(20 * 60);

        self::assertTrue($this->proofs->verify($payload));
    }

    public function testExpiredChallengeIsInvalid(): void
    {
        $payload = $this->solved();
        $this->clock->sleep(20 * 60 + 1);

        self::assertFalse($this->proofs->verify($payload));
        $signature = AltchaSolver::decode($payload)['signature'];
        self::assertIsString($signature);
        self::assertFalse($this->consumed->hasItem($signature), 'une preuve refusée n\'est pas consommée');
    }

    public function testChallengeExpiredAfterTwentyOneMinutesIsInvalid(): void
    {
        $payload = $this->solved();
        $this->clock->sleep(21 * 60);

        self::assertFalse($this->proofs->verify($payload));
    }

    public function testSameSolutionTwiceIsInvalidTheSecondTime(): void
    {
        $payload = $this->solved();

        self::assertTrue($this->proofs->verify($payload));
        self::assertFalse($this->proofs->verify($payload));
        // Un autre défi résolu reste valide.
        self::assertTrue($this->proofs->verify($this->solved()));
    }

    public function testProofConsumedAtIssueIsRefusedAtExactlyTwentyMinutes(): void
    {
        $payload = $this->solved();
        self::assertTrue($this->proofs->verify($payload));

        $this->clock->sleep(20 * 60);

        self::assertFalse($this->proofs->verify($payload));
    }

    public function testConsumedSignatureOutlivesChallengeByOneMinute(): void
    {
        $payload = $this->solved();
        self::assertTrue($this->proofs->verify($payload));
        $signature = AltchaSolver::decode($payload)['signature'];
        self::assertIsString($signature);

        // À +20:59, la preuve est de toute façon expirée par l'horloge ; l'entrée
        // reste pourtant en cache, la marge couvre la seconde « expires ».
        $this->clock->sleep(20 * 60 + 59);
        self::assertTrue($this->consumed->hasItem($signature));
        self::assertFalse($this->proofs->verify($payload));
        $this->clock->sleep(1);
        self::assertFalse($this->consumed->hasItem($signature));
    }

    public function testConsumptionDisablesEarlyExpiration(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects(self::once())->method('get')
            ->with(self::isString(), self::isCallable(), 0.0)
            ->willReturn(true);
        $proofs = new ProofOfWork(self::SECRET, $this->clock, $cache, 200);

        $proofs->verify($this->solved());
    }

    public function testReplayIsSharedBetweenInstances(): void
    {
        $payload = $this->solved();
        $other = new ProofOfWork(self::SECRET, $this->clock, $this->consumed, 200);

        self::assertTrue($other->verify($payload));
        self::assertFalse($this->proofs->verify($payload));
    }

    public function testChallengeFromAnotherSecretIsInvalid(): void
    {
        $other = new ProofOfWork('autre-secret', $this->clock, $this->consumed, 200);

        self::assertFalse($this->proofs->verify(AltchaSolver::solve($other->challenge())));
    }

    public function testMissingProofIsInvalid(): void
    {
        self::assertFalse($this->proofs->verify(null));
        self::assertFalse($this->proofs->verify(''));
    }

    public function testTamperedSignatureIsInvalid(): void
    {
        $fields = AltchaSolver::decode($this->solved());
        $signature = $fields['signature'];
        self::assertIsString($signature);
        $fields['signature'] = ('0' === $signature[0] ? '1' : '0') . substr($signature, 1);

        self::assertFalse($this->proofs->verify(AltchaSolver::payload($fields)));
    }

    public function testWrongNumberIsInvalid(): void
    {
        $fields = AltchaSolver::decode($this->solved());
        $number = $fields['number'];
        self::assertIsInt($number);
        $fields['number'] = $number + 1;

        self::assertFalse($this->proofs->verify(AltchaSolver::payload($fields)));
    }

    public function testTamperedExpiryIsInvalid(): void
    {
        $fields = AltchaSolver::decode($this->solved());
        $salt = $fields['salt'];
        self::assertIsString($salt);
        $fields['salt'] = (string) preg_replace('/expires=\d+/', 'expires=9999999999', $salt);
        $this->clock->sleep(21 * 60);

        self::assertFalse($this->proofs->verify(AltchaSolver::payload($fields)));
    }

    public function testSignedSaltWithoutExpiryIsInvalid(): void
    {
        self::assertTrue($this->proofs->verify($this->signed('abc?expires=' . ($this->clock->now()->getTimestamp() + 60) . '&', 7)));
        self::assertFalse($this->proofs->verify($this->signed('abc', 7)));
        self::assertFalse($this->proofs->verify($this->signed('abc?autre=1&', 7)));
        self::assertFalse($this->proofs->verify($this->signed('abc?expires=demain&', 7)));
        self::assertFalse($this->proofs->verify($this->signed('abc?expires[]=1&', 7)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformed(): iterable
    {
        yield 'pas du base64' => ['%%%pas-du-base64%%%'];
        yield 'base64 sans JSON' => [base64_encode('pas du JSON')];
        yield 'JSON scalaire' => [base64_encode('42')];
        yield 'JSON vide' => [base64_encode('{}')];
        yield 'JSON imbriqué' => [base64_encode('{"algorithm":{"a":{"b":1}}}')];
        yield 'champs manquants' => [AltchaSolver::payload(['algorithm' => 'SHA-256', 'number' => 1])];
        yield 'trop long' => [str_repeat('A', 4096)];
    }

    #[DataProvider('malformed')]
    public function testMalformedPayloadIsInvalid(string $payload): void
    {
        self::assertFalse($this->proofs->verify($payload));
    }

    public function testOversizedPayloadIsRefusedBeforeDecoding(): void
    {
        $payload = $this->signed('abc?expires=' . ($this->clock->now()->getTimestamp() + 60) . '&pad=' . str_repeat('x', 2000) . '&', 3);

        self::assertGreaterThan(ProofOfWork::MAX_PAYLOAD_LENGTH, \strlen($payload));
        self::assertFalse($this->proofs->verify($payload));
    }

    public function testPayloadAtMaxLengthIsAccepted(): void
    {
        $base = 'abc?expires=' . ($this->clock->now()->getTimestamp() + 60) . '&pad=';
        $pad = '';
        // Rembourre le sel jusqu'à la longueur maximale exacte de la charge utile encodée.
        while (\strlen($this->signed($base . $pad . 'x&', 3)) <= ProofOfWork::MAX_PAYLOAD_LENGTH) {
            $pad .= 'x';
        }
        $payload = $this->signed($base . $pad . '&', 3);

        self::assertLessThanOrEqual(ProofOfWork::MAX_PAYLOAD_LENGTH, \strlen($payload));
        self::assertTrue($this->proofs->verify($payload));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function wrongFields(): iterable
    {
        yield 'algorithme SHA-1' => [['algorithm' => 'SHA-1']];
        yield 'algorithme SHA-512' => [['algorithm' => 'SHA-512']];
        yield 'algorithme inconnu' => [['algorithm' => 'MD5']];
        yield 'nombre négatif' => [['number' => -1]];
        yield 'nombre en chaîne' => [['number' => '7']];
        yield 'nombre décimal' => [['number' => 7.5]];
        yield 'sel non textuel' => [['salt' => 12]];
        yield 'signature non textuelle' => [['signature' => 12]];
        yield 'défi non textuel' => [['challenge' => 12]];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('wrongFields')]
    public function testWrongFieldIsInvalid(array $overrides): void
    {
        $salt = 'abc?expires=' . ($this->clock->now()->getTimestamp() + 60) . '&';

        self::assertFalse($this->proofs->verify($this->signed($salt, 7, $overrides)));
    }

    public function testNegativeNumberWithMatchingSignatureIsInvalid(): void
    {
        $salt = 'abc?expires=' . ($this->clock->now()->getTimestamp() + 60) . '&';

        self::assertFalse($this->proofs->verify($this->signed($salt, -1)));
        self::assertTrue($this->proofs->verify($this->signed($salt, 0)));
    }
}
