<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portfolio;

use App\Blog\Domain\ArticleContent;
use App\Portfolio\Domain\CaseStudyContent;
use App\Portfolio\Domain\Figure;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Shared\Domain\Link;
use App\Shared\Domain\Slug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CaseStudyContentTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-10 15:00:00', new \DateTimeZone('Europe/Paris'));
    }

    private function draft(): CaseStudyContent
    {
        return new CaseStudyContent('Archilan', Slug::fromString('archilan'));
    }

    private function complete(): CaseStudyContent
    {
        return new CaseStudyContent('Archilan', Slug::fromString('archilan'), description: 'Une description', summary: 'Un résumé', body: 'Un corps');
    }

    private function figure(int|float|null $value = 1142, string $asOf = '2026-12-10', ?string $sourceUrl = null): Figure
    {
        return new Figure($value, 'Comptes créés', $asOf, sourceUrl: $sourceUrl);
    }

    /**
     * @param list<Figure> $figures
     *
     * @return list<array{field: string, message: string}>
     */
    private function figureViolations(array $figures): array
    {
        return $this->complete()->withChanges(['figures' => $figures])->violations(false, $this->now);
    }

    public function testDraftMayBeIncomplete(): void
    {
        self::assertSame([], $this->draft()->violations(false, $this->now));
    }

    public function testPublishingWithoutSummaryOrBodyIsRefused(): void
    {
        self::assertSame(
            [
                ['field' => 'description', 'message' => 'La description est obligatoire pour publier.'],
                ['field' => 'summary', 'message' => 'Le résumé est obligatoire pour publier.'],
                ['field' => 'body', 'message' => 'Le contenu est obligatoire pour publier.'],
            ],
            $this->draft()->violations(true, $this->now),
        );
        self::assertSame([], $this->complete()->violations(true, $this->now));
    }

    public function testCoverWithoutAltIsRefusedForPublication(): void
    {
        $content = $this->complete()->withChanges(['coverMediaId' => 'media-1']);

        self::assertSame([], $content->violations(false, $this->now));
        self::assertSame([['field' => 'coverAlt', 'message' => "Décrivez l'image de couverture."]], $content->violations(true, $this->now));
        self::assertSame([], $content->withChanges(['coverAlt' => 'Une image'])->violations(true, $this->now));
    }

    public function testTitleIsRequired(): void
    {
        $content = new CaseStudyContent('  ', Slug::fromString('archilan'));

        self::assertSame([['field' => 'title', 'message' => 'Le titre est obligatoire.']], $content->violations(false, $this->now));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function lengths(): iterable
    {
        yield 'title' => ['title', 120, '120 caractères maximum.'];
        yield 'seoTitle' => ['seoTitle', 70, '70 caractères maximum.'];
        yield 'description' => ['description', 160, '160 caractères maximum.'];
        yield 'client' => ['client', 80, '80 caractères maximum.'];
        yield 'period' => ['period', 40, '40 caractères maximum.'];
        yield 'role' => ['role', 80, '80 caractères maximum.'];
        yield 'summary' => ['summary', 300, '300 caractères maximum.'];
        yield 'body' => ['body', 100_000, "100\u{00A0}000 caractères maximum."];
        yield 'coverAlt' => ['coverAlt', 200, '200 caractères maximum.'];
    }

    #[DataProvider('lengths')]
    public function testMaximumLengths(string $field, int $max, string $message): void
    {
        $atMax = $this->complete()->withChanges([$field => str_repeat('é', $max)]);
        self::assertSame([], $atMax->violations(false, $this->now));

        $over = $this->complete()->withChanges([$field => str_repeat('é', $max + 1)]);
        self::assertSame([['field' => $field, 'message' => $message]], $over->violations(false, $this->now));
    }

    public function testStackHoldsAtMostTwentyShortItems(): void
    {
        $twenty = array_fill(0, 20, 'PHP');
        self::assertSame([], $this->complete()->withChanges(['stack' => $twenty])->violations(false, $this->now));

        self::assertSame(
            [['field' => 'stack', 'message' => '20 éléments maximum.']],
            $this->complete()->withChanges(['stack' => [...$twenty, 'Go']])->violations(false, $this->now),
        );
        self::assertSame(
            [
                ['field' => 'stack[0]', 'message' => 'Ce champ est obligatoire.'],
                ['field' => 'stack[2]', 'message' => '40 caractères maximum.'],
            ],
            $this->complete()->withChanges(['stack' => [' ', str_repeat('a', 40), str_repeat('a', 41)]])->violations(false, $this->now),
        );
    }

    public function testStackItemsAreTrimmedAndNonStringsReadAsEmpty(): void
    {
        $content = $this->complete()->withChanges(['stack' => [' PHP ', 3, 'Next.js']]);

        self::assertSame(['PHP', '', 'Next.js'], $content->stack);
    }

    public function testFigureDatedTomorrowIsRefused(): void
    {
        self::assertSame([], $this->figureViolations([$this->figure(asOf: '2026-12-10')]));
        self::assertSame(
            [['field' => 'figures[0].asOf', 'message' => 'La date ne peut pas être dans le futur.']],
            $this->figureViolations([$this->figure(asOf: '2026-12-11')]),
        );
    }

    public function testFigureDateIsComparedInParisTime(): void
    {
        // 23 h 30 UTC le 10 : il est déjà le 11 à Paris.
        $lateUtc = new \DateTimeImmutable('2026-12-10 23:30:00', new \DateTimeZone('UTC'));
        $content = $this->complete()->withChanges(['figures' => [$this->figure(asOf: '2026-12-11')]]);

        self::assertSame([], $content->violations(false, $lateUtc));
        self::assertNotSame([], $content->violations(false, $lateUtc->modify('-1 hour')));
    }

    public function testFigureDateMustBeAValidDate(): void
    {
        foreach (['2026-02-30', '10/12/2026', '2026-1-05', '26-12-10', '2026-12-10T00:00', 'hier'] as $bad) {
            self::assertSame(
                [['field' => 'figures[0].asOf', 'message' => 'Date invalide.']],
                $this->figureViolations([$this->figure(asOf: $bad)]),
                $bad,
            );
        }
        self::assertSame(
            [['field' => 'figures[0].asOf', 'message' => 'Ce champ est obligatoire.']],
            $this->figureViolations([$this->figure(asOf: '')]),
        );
    }

    public function testValueWithMoreThanTwoDecimalsIsRefused(): void
    {
        $decimals = [['field' => 'figures[0].value', 'message' => '2 décimales maximum.']];

        self::assertSame($decimals, $this->figureViolations([$this->figure(1.234)]));
        self::assertSame($decimals, $this->figureViolations([$this->figure(1.005)]));
        self::assertSame($decimals, $this->figureViolations([$this->figure(0.1 + 0.2)]));
        self::assertSame($decimals, $this->figureViolations([$this->figure(-0.001)]));
        foreach ([86.84, 1.1, 0.29, -12.5, 999_999_999_999.99, 0.01, 1142] as $ok) {
            self::assertSame([], $this->figureViolations([$this->figure($ok)]), (string) $ok);
        }
    }

    public function testValueMustBeFiniteAndBounded(): void
    {
        foreach ([\INF, -\INF, \NAN] as $bad) {
            self::assertSame(
                [['field' => 'figures[0].value', 'message' => 'Valeur invalide.']],
                $this->figureViolations([$this->figure($bad)]),
            );
        }
        $tooLarge = [['field' => 'figures[0].value', 'message' => "1\u{00A0}000\u{00A0}000\u{00A0}000\u{00A0}000 maximum, en valeur absolue."]];
        self::assertSame($tooLarge, $this->figureViolations([$this->figure(1_000_000_000_001)]));
        self::assertSame($tooLarge, $this->figureViolations([$this->figure(-1e12 - 0.5)]));
        self::assertSame($tooLarge, $this->figureViolations([$this->figure(1e15)]));
        self::assertSame([], $this->figureViolations([$this->figure(1e12), $this->figure(-1_000_000_000_000)]));
        self::assertSame(
            [['field' => 'figures[0].value', 'message' => 'Ce champ est obligatoire.']],
            $this->figureViolations([$this->figure(null)]),
        );
    }

    public function testIntegralFloatIsStoredAsInteger(): void
    {
        self::assertSame(12, $this->figure(12.0)->value);
        self::assertSame(12.5, $this->figure(12.5)->value);
        self::assertSame(-3, $this->figure(-3.0)->value);
        self::assertSame(1e15, $this->figure(1e15)->value);
        self::assertSame(1_000_000_000_000, $this->figure(1e12)->value);
        self::assertSame(-1_000_000_000_000, $this->figure(-1e12)->value);
        self::assertSame(1e12 + 1, $this->figure(1e12 + 1)->value);
        self::assertNan($this->figure(\NAN)->value);
    }

    public function testFigureConstructorTrimsAndDefaultsToExactValue(): void
    {
        $figure = new Figure(3, ' Libellé ', ' 2026-12-10 ', ' % ', sourceUrl: ' https://a.fr ');

        self::assertSame(
            ['value' => 3, 'unit' => '%', 'approximate' => false, 'label' => 'Libellé', 'asOf' => '2026-12-10', 'sourceUrl' => 'https://a.fr'],
            $figure->toArray(),
        );
        self::assertNull(new Figure(3, 'L', '2026-12-10', '  ')->unit);
    }

    public function testListsGivenWithKeysAreStoredAsLists(): void
    {
        $content = $this->complete()->withChanges([
            'stack' => [3 => 'PHP'],
            'figures' => [5 => $this->figure()],
            'links' => ['a' => ['label' => 'L', 'href' => '/']],
        ]);

        self::assertSame(['PHP'], $content->stack);
        self::assertSame([0], array_keys($content->figures));
        self::assertSame([0], array_keys($content->links));
    }

    public function testSourceUrlMustBeHttps(): void
    {
        $invalid = [['field' => 'figures[0].sourceUrl', 'message' => 'Adresse invalide : utilisez une adresse https://.']];

        foreach (['http://archilan.fr', 'javascript:alert(1)', '/realisations', 'https://', 'https:///chemin', 'https://a b', 'ftp://x', 'https://?x', 'https://:', 'https://#x'] as $bad) {
            self::assertSame($invalid, $this->figureViolations([$this->figure(sourceUrl: $bad)]), $bad);
        }
        self::assertSame([], $this->figureViolations([$this->figure(sourceUrl: 'https://archilan.fr/stats?x=1')]));
        self::assertSame([], $this->figureViolations([$this->figure(sourceUrl: 'HTTPS://archilan.fr')]));
        self::assertSame(
            [['field' => 'figures[0].sourceUrl', 'message' => '500 caractères maximum.']],
            $this->figureViolations([$this->figure(sourceUrl: 'https://a.fr/' . str_repeat('a', 488))]),
        );
        self::assertSame([], $this->figureViolations([$this->figure(sourceUrl: 'https://a.fr/' . str_repeat('a', 487))]));
    }

    public function testFigureLabelAndUnitRules(): void
    {
        self::assertSame(
            [
                ['field' => 'figures[0].unit', 'message' => '8 caractères maximum.'],
                ['field' => 'figures[0].label', 'message' => 'Ce champ est obligatoire.'],
                ['field' => 'figures[1].label', 'message' => '80 caractères maximum.'],
            ],
            $this->figureViolations([
                new Figure(1, ' ', '2026-12-10', unit: str_repeat('u', 9)),
                new Figure(1, str_repeat('l', 81), '2026-12-10', unit: str_repeat('u', 8)),
            ]),
        );
        self::assertSame([], $this->figureViolations([new Figure(1, str_repeat('l', 80), '2026-12-10')]));
    }

    public function testNinthFigureIsRefused(): void
    {
        $eight = array_fill(0, 8, $this->figure());

        self::assertSame([], $this->figureViolations($eight));
        self::assertSame(
            [['field' => 'figures', 'message' => '8 éléments maximum.']],
            $this->figureViolations([...$eight, $this->figure()]),
        );
    }

    public function testFigureRoundTripsThroughArrayAndTrims(): void
    {
        $figure = Figure::fromArray([
            'value' => 86.84,
            'unit' => ' % ',
            'approximate' => true,
            'label' => ' Disponibilité ',
            'asOf' => ' 2026-12-01 ',
            'sourceUrl' => ' ',
        ]);

        self::assertSame(
            ['value' => 86.84, 'unit' => '%', 'approximate' => true, 'label' => 'Disponibilité', 'asOf' => '2026-12-01', 'sourceUrl' => null],
            $figure->toArray(),
        );
        self::assertEquals($figure, Figure::fromArray($figure->toArray()));
    }

    public function testFigureFromArrayToleratesMissingOrWrongValues(): void
    {
        $figure = Figure::fromArray(['value' => '12', 'approximate' => 'oui']);

        self::assertSame(
            ['value' => null, 'unit' => null, 'approximate' => false, 'label' => '', 'asOf' => '', 'sourceUrl' => null],
            $figure->toArray(),
        );
        self::assertSame(7, Figure::fromArray(['value' => 7])->value);
    }

    public function testLinksAreCountedAndChecked(): void
    {
        $link = Link::fromArray(['label' => 'Le site', 'href' => 'https://archilan.fr']);
        $five = array_fill(0, 5, $link);

        self::assertSame([], $this->complete()->withChanges(['links' => $five])->violations(false, $this->now));
        self::assertSame(
            [['field' => 'links', 'message' => '5 éléments maximum.']],
            $this->complete()->withChanges(['links' => [...$five, $link]])->violations(false, $this->now),
        );
        self::assertSame(
            [['field' => 'links[1].href', 'message' => Link::INVALID_HREF]],
            $this->complete()->withChanges(['links' => [$link, ['label' => 'Mauvais', 'href' => 'javascript:x']]])->violations(false, $this->now),
        );
    }

    public function testViolationsAreListedInFieldOrder(): void
    {
        $content = new CaseStudyContent(
            '',
            Slug::fromString('archilan'),
            seoTitle: str_repeat('s', 71),
            client: str_repeat('c', 81),
            stack: [''],
            figures: [$this->figure(asOf: '2027-01-01')],
            coverMediaId: 'media-1',
            links: [Link::fromArray(['label' => '', 'href' => '/'])],
        );

        self::assertSame(
            ['title', 'seoTitle', 'client', 'stack[0]', 'figures[0].asOf', 'links[0].label', 'description', 'summary', 'body', 'coverAlt'],
            array_column($content->violations(true, $this->now), 'field'),
        );
    }

    public function testConstructorTrimsAndNullsEmptyOptionalTexts(): void
    {
        $content = new CaseStudyContent(
            '  Titre  ',
            Slug::fromString('titre'),
            seoTitle: '  ',
            description: ' d ',
            client: ' Client ',
            period: ' ',
            role: '',
            summary: ' r ',
            body: "\n corps \n",
            stack: [' PHP '],
            coverMediaId: ' ',
            coverAlt: ' alt ',
        );

        self::assertSame('Titre', $content->title);
        self::assertNull($content->seoTitle);
        self::assertSame('d', $content->description);
        self::assertSame('Client', $content->client);
        self::assertNull($content->period);
        self::assertNull($content->role);
        self::assertSame('r', $content->summary);
        self::assertSame('corps', $content->body);
        self::assertSame(['PHP'], $content->stack);
        self::assertNull($content->coverMediaId);
        self::assertSame('alt', $content->coverAlt);
    }

    public function testWithChangesReplacesOnlyGivenFields(): void
    {
        $content = $this->complete()->withChanges([
            'client' => 'ArchiLAN',
            'slug' => 'autre',
            'figures' => [$this->figure()->toArray()],
            'links' => [['label' => 'Site', 'href' => 'https://archilan.fr']],
        ]);

        self::assertSame('Archilan', $content->title);
        self::assertSame('ArchiLAN', $content->client);
        self::assertSame('autre', $content->slug->value);
        self::assertSame('Un résumé', $content->summary);
        self::assertEquals([$this->figure()], $content->figures);
        self::assertSame([['label' => 'Site', 'href' => 'https://archilan.fr']], array_map(static fn(Link $l): array => $l->toArray(), $content->links));
        self::assertSame('autre', $content->withChanges(['slug' => Slug::fromString('autre')])->slug->value);
        self::assertNull($content->withChanges(['client' => null])->client);
    }

    public function testWithChangesRefusesBadSlugAsCaseStudyViolation(): void
    {
        try {
            $this->draft()->withChanges(['slug' => 'Bad_Slug']);
            self::fail('InvalidCaseStudy attendue.');
        } catch (InvalidCaseStudy $e) {
            self::assertSame(
                [['field' => 'slug', 'message' => 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.']],
                $e->violations,
            );
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function programmingErrors(): iterable
    {
        yield 'clé inconnue' => [['categoryId' => 'x']];
        yield 'titre non textuel' => [['title' => 3]];
        yield 'titre null' => [['title' => null]];
        yield 'client non textuel' => [['client' => 3]];
        yield 'slug null' => [['slug' => null]];
        yield 'stack non liste' => [['stack' => 'PHP']];
        yield 'figures non liste' => [['figures' => 'x']];
        yield 'liens non liste' => [['links' => null]];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('programmingErrors')]
    public function testWithChangesRefusesProgrammingErrors(array $changes): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->draft()->withChanges($changes);
    }

    public function testChangedFieldsAreSortedAndEqualsUsesThem(): void
    {
        $base = $this->complete();
        $changed = $base->withChanges([
            'title' => 'T', 'seoTitle' => 'S', 'slug' => 'x', 'description' => 'D', 'client' => 'C', 'period' => 'P',
            'role' => 'R', 'summary' => 'Sm', 'body' => 'B', 'stack' => ['PHP'], 'figures' => [$this->figure()],
            'coverMediaId' => 'm', 'coverAlt' => 'a', 'links' => [['label' => 'L', 'href' => '/']],
        ]);

        self::assertSame(
            ['body', 'client', 'coverAlt', 'coverMediaId', 'description', 'figures', 'links', 'period', 'role', 'seoTitle', 'slug', 'stack', 'summary', 'title'],
            $base->changedFields($changed),
        );
        self::assertFalse($base->equals($changed));
        self::assertTrue($base->equals($this->complete()));
        self::assertTrue($changed->equals($changed->withChanges(['title' => ' T ', 'stack' => [' PHP ']])));
        self::assertSame([], $changed->changedFields($changed));
    }

    public function testFiguresAndLinksAreComparedByValue(): void
    {
        $a = $this->complete()->withChanges(['figures' => [$this->figure(12)], 'links' => [['label' => 'L', 'href' => '/']]]);
        $b = $this->complete()->withChanges(['figures' => [$this->figure(12.0)->toArray()], 'links' => [Link::fromArray(['label' => 'L', 'href' => '/'])]]);

        self::assertSame([], $a->changedFields($b));
        self::assertSame(['figures'], $a->changedFields($a->withChanges(['figures' => [$this->figure(12.5)]])));
        self::assertSame(['links'], $a->changedFields($a->withChanges(['links' => [['label' => 'L', 'href' => '/x']]])));
    }

    public function testRebaseCarriesNonConflictingFields(): void
    {
        $oldBase = $this->complete();
        $revision = $oldBase->withChanges(['title' => 'Révision', 'stack' => ['PHP']]);
        $newBase = $oldBase->withChanges(['title' => 'Jean', 'figures' => [$this->figure()], 'client' => 'Client']);

        $rebased = $revision->rebase($oldBase, $newBase);

        self::assertSame('Révision', $rebased->title);
        self::assertSame(['PHP'], $rebased->stack);
        self::assertEquals([$this->figure()], $rebased->figures);
        self::assertSame('Client', $rebased->client);
    }

    public function testRebaseCarriesEveryField(): void
    {
        $oldBase = $this->complete();
        $newBase = $oldBase->withChanges([
            'title' => 'T', 'seoTitle' => 'S', 'slug' => 'x', 'description' => 'D', 'client' => 'C', 'period' => 'P',
            'role' => 'R', 'summary' => 'Sm', 'body' => 'B', 'stack' => ['PHP'], 'figures' => [$this->figure()],
            'coverMediaId' => 'm', 'coverAlt' => 'a', 'links' => [['label' => 'L', 'href' => '/']],
        ]);

        self::assertSame([], $oldBase->rebase($oldBase, $newBase)->changedFields($newBase));
    }

    public function testComparingWithAnotherContentTypeIsAProgrammingError(): void
    {
        $other = new ArticleContent('Titre', Slug::fromString('titre'));

        foreach ([
            fn(): bool => $this->complete()->equals($other),
            fn(): array => $this->complete()->changedFields($other),
            fn(): CaseStudyContent => $this->complete()->rebase($other, $this->complete()),
            fn(): CaseStudyContent => $this->complete()->rebase($this->complete(), $other),
        ] as $call) {
            try {
                $call();
                self::fail('LogicException attendue.');
            } catch (\LogicException $e) {
                self::assertStringContainsString('CaseStudyContent', $e->getMessage());
            }
        }
    }

    public function testToArrayIsTheCanonicalFormAndRoundTrips(): void
    {
        $content = $this->complete()->withChanges([
            'seoTitle' => 'SEO', 'client' => 'C', 'period' => 'P', 'role' => 'R', 'stack' => ['PHP', 'Next.js'],
            'figures' => [$this->figure(86.84, sourceUrl: 'https://archilan.fr')], 'coverMediaId' => 'm', 'coverAlt' => 'a',
            'links' => [['label' => 'Site', 'href' => 'https://archilan.fr']],
        ]);

        $array = $content->toArray();

        self::assertSame([
            'title' => 'Archilan',
            'seoTitle' => 'SEO',
            'slug' => 'archilan',
            'description' => 'Une description',
            'client' => 'C',
            'period' => 'P',
            'role' => 'R',
            'summary' => 'Un résumé',
            'body' => 'Un corps',
            'stack' => ['PHP', 'Next.js'],
            'figures' => [['value' => 86.84, 'unit' => null, 'approximate' => false, 'label' => 'Comptes créés', 'asOf' => '2026-12-10', 'sourceUrl' => 'https://archilan.fr']],
            'coverMediaId' => 'm',
            'coverAlt' => 'a',
            'links' => [['label' => 'Site', 'href' => 'https://archilan.fr']],
        ], $array);
        self::assertSame($array, CaseStudyContent::fromArray($array)->toArray());
        self::assertSame($array, CaseStudyContent::fromArray(array_reverse($array, true))->toArray());
    }

    public function testFromArrayIsTolerantExceptForTheSlug(): void
    {
        $content = CaseStudyContent::fromArray([
            'slug' => 'archilan',
            'title' => 3,
            'seoTitle' => ' ',
            'stack' => [' PHP ', 4],
            'figures' => ['x', ['value' => 12.0, 'label' => 'L', 'asOf' => '2026-12-10']],
            'links' => 'x',
        ]);

        self::assertSame('', $content->title);
        self::assertNull($content->seoTitle);
        self::assertSame('', $content->description);
        self::assertNull($content->client);
        self::assertSame(['PHP', ''], $content->stack);
        self::assertSame([null, 12], array_map(static fn(Figure $figure): int|float|null => $figure->value, $content->figures));
        self::assertSame([], $content->links);

        foreach ([[], ['slug' => 'Pas Un Slug'], ['slug' => 3]] as $data) {
            try {
                CaseStudyContent::fromArray($data);
                self::fail('InvalidCaseStudy attendue.');
            } catch (InvalidCaseStudy $e) {
                self::assertSame('slug', $e->violations[0]['field']);
            }
        }
    }

    public function testMarkdownFieldsExposeTheBody(): void
    {
        self::assertSame(
            [['field' => 'body', 'markdown' => 'Un corps', 'maxLength' => 100_000]],
            $this->complete()->markdownFields(),
        );
    }
}
