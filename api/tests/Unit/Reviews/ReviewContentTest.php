<?php

declare(strict_types=1);

namespace App\Tests\Unit\Reviews;

use App\Reviews\Domain\InvalidReview;
use App\Reviews\Domain\ReviewContent;
use App\Reviews\Domain\ReviewSource;
use PHPUnit\Framework\TestCase;

final class ReviewContentTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        // 23 h 30 à Paris le 10 décembre : déjà le 10 décembre à 22 h 30 UTC.
        $this->now = new \DateTimeImmutable('2026-12-10 22:30:00', new \DateTimeZone('UTC'));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<array{field: string, message: string}>
     */
    private function violations(array $data): array
    {
        try {
            ReviewContent::fromArray($data, $this->now);
        } catch (InvalidReview $e) {
            return $e->violations;
        }

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function minimal(): array
    {
        return ['text' => 'Très bon travail.', 'author' => 'Claire', 'source' => 'malt'];
    }

    public function testMinimalContentWithTrimmedTextsAndEmptyOptionalsAsNull(): void
    {
        $content = ReviewContent::fromArray([
            'text' => '  Très bon travail.  ',
            'author' => ' Claire ',
            'authorRole' => '  ',
            'source' => 'malt',
            'sourceUrl' => ' ',
            'rating' => null,
            'receivedOn' => '',
        ], $this->now);

        self::assertSame('Très bon travail.', $content->text);
        self::assertSame('Claire', $content->author);
        self::assertNull($content->authorRole);
        self::assertSame(ReviewSource::Malt, $content->source);
        self::assertNull($content->sourceUrl);
        self::assertNull($content->rating);
        self::assertNull($content->receivedOn);
        self::assertSame([
            'text' => 'Très bon travail.',
            'author' => 'Claire',
            'authorRole' => null,
            'source' => 'malt',
            'sourceUrl' => null,
            'rating' => null,
            'receivedOn' => null,
        ], $content->toArray());
    }

    public function testCompleteContent(): void
    {
        $content = ReviewContent::fromArray([
            'text' => 'Très bon travail.',
            'author' => 'Claire',
            'authorRole' => ' CTO ',
            'source' => 'linkedin',
            'sourceUrl' => ' https://linkedin.com/in/claire ',
            'rating' => 5,
            'receivedOn' => '2026-12-10',
        ], $this->now);

        self::assertSame([
            'text' => 'Très bon travail.',
            'author' => 'Claire',
            'authorRole' => 'CTO',
            'source' => 'linkedin',
            'sourceUrl' => 'https://linkedin.com/in/claire',
            'rating' => 5,
            'receivedOn' => '2026-12-10',
        ], $content->toArray());
        self::assertInstanceOf(\DateTimeImmutable::class, $content->receivedOn);
        self::assertSame('2026-12-10 00:00:00 Europe/Paris', $content->receivedOn->format('Y-m-d H:i:s e'));
    }

    public function testEverySource(): void
    {
        foreach (['codeur', 'linkedin', 'malt', 'google', 'autre'] as $source) {
            $content = ReviewContent::fromArray(['source' => $source] + $this->minimal(), $this->now);
            self::assertSame($source, $content->source->value);
        }
    }

    public function testRequiredFields(): void
    {
        self::assertSame([
            ['field' => 'text', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'author', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'source', 'message' => 'Ce champ est obligatoire.'],
        ], $this->violations(['text' => ' ', 'author' => '']));
    }

    public function testUnknownSourceIsInvalid(): void
    {
        self::assertSame([['field' => 'source', 'message' => 'Valeur invalide.']], $this->violations(['source' => 'facebook'] + $this->minimal()));
        self::assertSame([['field' => 'source', 'message' => 'Valeur invalide.']], $this->violations(['source' => 'Malt'] + $this->minimal()));
    }

    public function testLengths(): void
    {
        $data = [
            'text' => str_repeat('a', 1001),
            'author' => str_repeat('é', 81),
            'authorRole' => str_repeat('r', 121),
            'sourceUrl' => 'https://a.fr/' . str_repeat('a', 488),
        ] + $this->minimal();

        self::assertSame([
            ['field' => 'text', 'message' => "1\u{00A0}000 caractères maximum."],
            ['field' => 'author', 'message' => '80 caractères maximum.'],
            ['field' => 'authorRole', 'message' => '120 caractères maximum.'],
            ['field' => 'sourceUrl', 'message' => '500 caractères maximum.'],
        ], $this->violations($data));

        self::assertSame([], $this->violations([
            'text' => str_repeat('a', 1000),
            'author' => str_repeat('é', 80),
            'authorRole' => str_repeat('r', 120),
            'sourceUrl' => 'https://a.fr/' . str_repeat('a', 487),
        ] + $this->minimal()));
    }

    public function testSourceUrlMustBeHttpsWithHost(): void
    {
        $invalid = [['field' => 'sourceUrl', 'message' => 'Adresse invalide : utilisez une adresse https://.']];
        foreach (['http://malt.fr', 'javascript:alert(1)', '/avis', 'https://', 'https://?x', 'https://:'] as $bad) {
            self::assertSame($invalid, $this->violations(['sourceUrl' => $bad] + $this->minimal()), $bad);
        }
        self::assertSame([], $this->violations(['sourceUrl' => 'https://www.malt.fr/profile/x'] + $this->minimal()));
        self::assertSame([], $this->violations(['sourceUrl' => null] + $this->minimal()));
    }

    public function testRatingFromOneToFive(): void
    {
        foreach ([1, 2, 3, 4, 5] as $rating) {
            self::assertSame($rating, ReviewContent::fromArray(['rating' => $rating] + $this->minimal(), $this->now)->rating);
        }
        foreach ([0, 6, -1] as $rating) {
            self::assertSame([['field' => 'rating', 'message' => 'Valeur invalide.']], $this->violations(['rating' => $rating] + $this->minimal()), (string) $rating);
        }
    }

    public function testRatingOfAnotherTypeIsReadAsAbsent(): void
    {
        self::assertNull(ReviewContent::fromArray(['rating' => '5'] + $this->minimal(), $this->now)->rating);
    }

    public function testReceivedOnIsAParisDateNotInTheFuture(): void
    {
        // Le 10 décembre est déjà commencé à Paris : accepté ; le 11, non.
        self::assertSame([], $this->violations(['receivedOn' => '2026-12-10'] + $this->minimal()));
        self::assertSame(
            [['field' => 'receivedOn', 'message' => 'La date ne peut pas être dans le futur.']],
            $this->violations(['receivedOn' => '2026-12-11'] + $this->minimal()),
        );
    }

    public function testMalformedDate(): void
    {
        foreach (['2026-02-30', '10/12/2026', '2026-12-1', '2026-12-10T10:00:00', 'hier', ' 2026-12-10x'] as $bad) {
            self::assertSame(
                [['field' => 'receivedOn', 'message' => 'Date invalide.']],
                $this->violations(['receivedOn' => $bad] + $this->minimal()),
                $bad,
            );
        }
    }

    public function testWithChangesKeepsOtherFieldsAndRevalidates(): void
    {
        $content = ReviewContent::fromArray(['rating' => 4, 'receivedOn' => '2026-11-02'] + $this->minimal(), $this->now);

        $changed = $content->withChanges(['author' => 'Claire D.', 'rating' => null], $this->now);

        self::assertSame([
            'text' => 'Très bon travail.',
            'author' => 'Claire D.',
            'authorRole' => null,
            'source' => 'malt',
            'sourceUrl' => null,
            'rating' => null,
            'receivedOn' => '2026-11-02',
        ], $changed->toArray());
        self::assertSame(['author', 'rating'], $content->changedFields($changed));
        self::assertSame([], $content->changedFields($content->withChanges([], $this->now)));

        $this->expectException(InvalidReview::class);
        $content->withChanges(['rating' => 9], $this->now);
    }

    public function testUnknownChangeIsAProgrammingError(): void
    {
        $content = ReviewContent::fromArray($this->minimal(), $this->now);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Champ inconnu : note.');
        $content->withChanges(['note' => 5], $this->now);
    }

    public function testChangedFieldsAreSortedAndCoverEveryField(): void
    {
        $a = ReviewContent::fromArray($this->minimal(), $this->now);
        $b = ReviewContent::fromArray([
            'text' => 'Autre',
            'author' => 'Paul',
            'authorRole' => 'CTO',
            'source' => 'google',
            'sourceUrl' => 'https://g.co',
            'rating' => 3,
            'receivedOn' => '2026-01-01',
        ], $this->now);

        self::assertSame(['author', 'authorRole', 'rating', 'receivedOn', 'source', 'sourceUrl', 'text'], $a->changedFields($b));
    }

    public function testInvalidReviewBecause(): void
    {
        $e = InvalidReview::because('rating', 'Valeur invalide.');

        self::assertSame([['field' => 'rating', 'message' => 'Valeur invalide.']], $e->violations);
        self::assertSame('Valeur invalide.', $e->getMessage());
        self::assertSame('Avis invalide.', InvalidReview::withViolations([])->getMessage());
    }
}
