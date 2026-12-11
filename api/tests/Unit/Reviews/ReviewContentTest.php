<?php

declare(strict_types=1);

namespace App\Tests\Unit\Reviews;

use App\Reviews\Domain\InvalidReview;
use App\Reviews\Domain\ReviewContent;
use App\Reviews\Domain\ReviewSource;
use PHPUnit\Framework\Attributes\DataProvider;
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
        return ['text' => 'Très bon travail.', 'author' => 'Claire', 'source' => 'malt', 'sourceUrl' => 'https://www.malt.fr/profile/claire'];
    }

    public function testMinimalContentWithTrimmedTextsAndEmptyOptionalsAsNull(): void
    {
        $content = ReviewContent::fromArray([
            'text' => '  Très bon travail.  ',
            'author' => ' Claire ',
            'authorRole' => '  ',
            'source' => 'malt',
            'sourceUrl' => ' https://www.malt.fr/profile/claire ',
            'rating' => null,
            'receivedOn' => '',
        ], $this->now);

        self::assertSame('Très bon travail.', $content->text);
        self::assertSame('Claire', $content->author);
        self::assertNull($content->authorRole);
        self::assertSame(ReviewSource::Malt, $content->source);
        self::assertSame('https://www.malt.fr/profile/claire', $content->sourceUrl);
        self::assertNull($content->rating);
        self::assertNull($content->receivedOn);
        self::assertSame([
            'text' => 'Très bon travail.',
            'author' => 'Claire',
            'authorRole' => null,
            'source' => 'malt',
            'sourceUrl' => 'https://www.malt.fr/profile/claire',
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

    public function testOnlyVerifiableSources(): void
    {
        foreach (['malt' => 'https://malt.fr/x', 'codeur' => 'https://codeur.com/x', 'linkedin' => 'https://linkedin.com/x'] as $source => $url) {
            $content = ReviewContent::fromArray(['source' => $source, 'sourceUrl' => $url] + $this->minimal(), $this->now);
            self::assertSame($source, $content->source->value);
        }
        foreach (['google', 'autre'] as $removed) {
            self::assertSame([['field' => 'source', 'message' => 'Valeur invalide.']], $this->violations(['source' => $removed] + $this->minimal()), $removed);
        }
    }

    public function testSourceLabels(): void
    {
        self::assertSame('Malt', ReviewSource::Malt->label());
        self::assertSame('Codeur', ReviewSource::Codeur->label());
        self::assertSame('LinkedIn', ReviewSource::Linkedin->label());
    }

    public function testRequiredFields(): void
    {
        self::assertSame([
            ['field' => 'text', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'author', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'source', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'sourceUrl', 'message' => 'Ce champ est obligatoire.'],
        ], $this->violations(['text' => ' ', 'author' => '']));
    }

    public function testSourceUrlIsRequired(): void
    {
        foreach ([null, '', '   '] as $empty) {
            self::assertSame(
                [['field' => 'sourceUrl', 'message' => 'Ce champ est obligatoire.']],
                $this->violations(['sourceUrl' => $empty] + $this->minimal()),
                var_export($empty, true),
            );
        }
        $withoutUrl = $this->minimal();
        unset($withoutUrl['sourceUrl']);
        self::assertSame([['field' => 'sourceUrl', 'message' => 'Ce champ est obligatoire.']], $this->violations($withoutUrl));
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
            'sourceUrl' => 'https://malt.fr/' . str_repeat('a', 485),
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
            'sourceUrl' => 'https://malt.fr/' . str_repeat('a', 484),
        ] + $this->minimal()));
    }

    public function testSourceUrlMustBeHttpsWithHost(): void
    {
        $invalid = [['field' => 'sourceUrl', 'message' => 'Adresse invalide : utilisez une adresse https://.']];
        foreach (['http://malt.fr', 'javascript:alert(1)', '/avis', 'https://', 'https://?x', 'https://:'] as $bad) {
            self::assertSame($invalid, $this->violations(['sourceUrl' => $bad] + $this->minimal()), $bad);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function matchingHosts(): iterable
    {
        yield 'malt.fr' => ['malt', 'https://malt.fr/profile/x'];
        yield 'www.malt.fr' => ['malt', 'https://www.malt.fr/profile/x'];
        yield 'malt.com' => ['malt', 'https://malt.com/x'];
        yield 'fr.malt.com' => ['malt', 'https://fr.malt.com/x'];
        yield 'majuscules' => ['malt', 'https://WWW.Malt.FR/x'];
        yield 'port' => ['malt', 'https://www.malt.fr:443/x'];
        yield 'requête sans chemin' => ['malt', 'https://malt.fr?avis=1'];
        yield 'codeur.com' => ['codeur', 'https://codeur.com/-claire'];
        yield 'www.codeur.com' => ['codeur', 'https://www.codeur.com/-claire'];
        yield 'linkedin.com' => ['linkedin', 'https://linkedin.com/in/jean'];
        yield 'www.linkedin.com' => ['linkedin', 'https://www.linkedin.com/in/jean'];
        yield 'fr.linkedin.com' => ['linkedin', 'https://fr.linkedin.com/in/jean'];
    }

    #[DataProvider('matchingHosts')]
    public function testSourceUrlHostMatchesTheSource(string $source, string $url): void
    {
        self::assertSame([], $this->violations(['source' => $source, 'sourceUrl' => $url] + $this->minimal()));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function mismatchingHosts(): iterable
    {
        yield 'suffixe collé' => ['malt', 'https://evilmalt.fr/x', 'Malt'];
        yield 'suffixe collé .com' => ['malt', 'https://notmalt.com/x', 'Malt'];
        yield 'domaine en préfixe' => ['malt', 'https://malt.fr.evil.com/x', 'Malt'];
        yield 'domaine dans le chemin' => ['malt', 'https://evil.com/malt.fr', 'Malt'];
        yield 'domaine dans la requête' => ['malt', 'https://evil.com?u=malt.fr', 'Malt'];
        yield 'autre extension' => ['malt', 'https://malt.de/x', 'Malt'];
        yield 'autre plateforme' => ['malt', 'https://codeur.com/x', 'Malt'];
        yield 'codeur.fr' => ['codeur', 'https://codeur.fr/x', 'Codeur'];
        yield 'faux codeur' => ['codeur', 'https://xcodeur.com/x', 'Codeur'];
        yield 'codeur en préfixe' => ['codeur', 'https://codeur.com.evil.io/x', 'Codeur'];
        yield 'linkedin.fr' => ['linkedin', 'https://linkedin.fr/in/x', 'LinkedIn'];
        yield 'faux linkedin' => ['linkedin', 'https://fakelinkedin.com/in/x', 'LinkedIn'];
        yield 'lien raccourci' => ['linkedin', 'https://lnkd.in/x', 'LinkedIn'];
        yield 'adresse IP' => ['linkedin', 'https://[2001:db8::1]/x', 'LinkedIn'];
    }

    #[DataProvider('mismatchingHosts')]
    public function testSourceUrlFromAnotherHostIsRefused(string $source, string $url, string $label): void
    {
        self::assertSame(
            [['field' => 'sourceUrl', 'message' => \sprintf("Le lien doit mener à l'avis sur %s.", $label)]],
            $this->violations(['source' => $source, 'sourceUrl' => $url] + $this->minimal()),
        );
    }

    public function testUnknownSourceDoesNotAlsoReportTheLink(): void
    {
        self::assertSame(
            [['field' => 'source', 'message' => 'Valeur invalide.']],
            $this->violations(['source' => 'google', 'sourceUrl' => 'https://g.co/x'] + $this->minimal()),
        );
    }

    public function testChangingTheSourceAloneRevalidatesTheExistingLink(): void
    {
        $content = ReviewContent::fromArray($this->minimal(), $this->now);

        try {
            $content->withChanges(['source' => 'linkedin'], $this->now);
            self::fail('InvalidReview attendu.');
        } catch (InvalidReview $e) {
            self::assertSame([['field' => 'sourceUrl', 'message' => "Le lien doit mener à l'avis sur LinkedIn."]], $e->violations);
        }

        $moved = $content->withChanges(['source' => 'codeur', 'sourceUrl' => 'https://www.codeur.com/-claire'], $this->now);
        self::assertSame(['source', 'sourceUrl'], $content->changedFields($moved));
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
            'sourceUrl' => 'https://www.malt.fr/profile/claire',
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
            'source' => 'linkedin',
            'sourceUrl' => 'https://www.linkedin.com/in/paul',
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
