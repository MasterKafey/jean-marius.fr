<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pages;

use App\Pages\Domain\Block\Blocks;
use App\Pages\Domain\Block\BlockType;
use App\Pages\Domain\InvalidPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BlocksTest extends TestCase
{
    use PageFixtures;

    private const string REQUIRED = 'Ce champ est obligatoire.';

    /**
     * @param list<array<mixed>> $blocks
     *
     * @return list<array{field: string, message: string}>
     */
    private function violations(array $blocks): array
    {
        return Blocks::fromArray($blocks)->violations();
    }

    /**
     * @param list<array{field: string, message: string}> $expected
     * @param list<array<mixed>>                          $blocks
     */
    private function assertViolations(array $expected, array $blocks): void
    {
        self::assertSame($expected, $this->violations($blocks));
    }

    public function testEveryBlockTypeRoundTripsInCanonicalForm(): void
    {
        $blocks = Blocks::fromArray(self::fullBlocks());

        self::assertSame(self::fullBlocks(), $blocks->toArray());
        self::assertSame([], $blocks->violations());
        self::assertCount(\count(BlockType::cases()), $blocks->items);
        self::assertSame(
            array_map(static fn(BlockType $type): string => $type->value, BlockType::cases()),
            array_map(static fn(array $block): mixed => $block['type'], self::fullBlocks()),
        );
    }

    public function testEmptyListIsValid(): void
    {
        self::assertSame([], Blocks::empty()->toArray());
        self::assertSame([], Blocks::empty()->violations());
    }

    public function testHeroAtSecondPositionIsRefused(): void
    {
        $this->assertViolations([['field' => 'blocks[1].type', 'message' => "L'accroche doit être le premier bloc."]], [self::richText(2), self::fullBlock('hero')]);
    }

    public function testTwoHeroesAreRefused(): void
    {
        $this->assertViolations([['field' => 'blocks[1].type', 'message' => 'Une seule accroche par page.']], [self::fullBlock('hero'), self::with(self::fullBlock('hero'), ['id'], self::id(2))]);
    }

    public function testThirtyBlocksAreAcceptedAndThirtyOneRefused(): void
    {
        $blocks = array_map(static fn(int $n): array => self::richText($n), range(1, 30));
        $this->assertViolations([], $blocks);

        $blocks[] = self::richText(31);
        $this->assertViolations([['field' => 'blocks', 'message' => '30 éléments maximum.']], $blocks);
    }

    public function testUnknownTypesAreRefused(): void
    {
        try {
            Blocks::fromArray([
                self::richText(1),
                self::with(self::richText(2), ['type'], 'carousel'),
                self::with(self::richText(3), ['type'], null, true),
                'pas un bloc',
                self::with(self::richText(5), ['type'], 7),
            ]);
            self::fail('Un type inconnu doit être refusé.');
        } catch (InvalidPage $e) {
            self::assertSame(
                [
                    ['field' => 'blocks[1].type', 'message' => 'Type de bloc inconnu.'],
                    ['field' => 'blocks[2].type', 'message' => 'Type de bloc inconnu.'],
                    ['field' => 'blocks[3].type', 'message' => 'Type de bloc inconnu.'],
                    ['field' => 'blocks[4].type', 'message' => 'Type de bloc inconnu.'],
                ],
                $e->violations,
            );
        }
    }

    public function testDuplicateIdsAreRefused(): void
    {
        $this->assertViolations([['field' => 'blocks[2].id', 'message' => 'Cet identifiant de bloc est déjà utilisé.']], [self::richText(1), self::richText(2), self::richText(1)]);
    }

    public function testIdsAreNormalizedToLowercase(): void
    {
        $id = 'ABCDEF01-2345-4789-8ABC-DEF012345678';
        $blocks = Blocks::fromArray([self::with(self::richText(1), ['id'], $id), self::with(self::richText(2), ['id'], strtolower($id))]);

        self::assertSame(strtolower($id), $blocks->items[0]->id);
        self::assertSame([['field' => 'blocks[1].id', 'message' => 'Cet identifiant de bloc est déjà utilisé.']], $blocks->violations());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidIds(): iterable
    {
        yield 'absent' => [null];
        yield 'vide' => ['  '];
        yield 'pas un UUID' => ['bloc-1'];
        yield 'trop court' => ['00000000-0000-4000-8000-00000000001'];
        yield 'préfixé' => ['x00000000-0000-4000-8000-000000000001'];
        yield 'suffixé' => ['00000000-0000-4000-8000-000000000001x'];
        yield 'nombre' => [12];
    }

    #[DataProvider('invalidIds')]
    public function testInvalidIdIsRequired(mixed $id): void
    {
        $block = null === $id ? self::with(self::richText(1), ['id'], null, true) : self::with(self::richText(1), ['id'], $id);

        $this->assertViolations([['field' => 'blocks[0].id', 'message' => self::REQUIRED]], [$block]);
    }

    public function testTwoMissingIdsAreNotReportedAsDuplicates(): void
    {
        $this->assertViolations([['field' => 'blocks[0].id', 'message' => self::REQUIRED], ['field' => 'blocks[1].id', 'message' => self::REQUIRED]], [self::with(self::richText(1), ['id'], ''), self::with(self::richText(2), ['id'], '')]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedHrefs(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'ftp' => ['ftp://x'];
        yield 'http' => ['http://example.com'];
        yield 'relatif sans barre' => ['offre'];
        yield 'protocole relatif' => ['//evil.example'];
        yield 'barre et antislash' => ['/\evil.example'];
        yield 'https sans hôte' => ['https://'];
        yield 'https avec barre' => ['https:///chemin'];
        yield 'mailto vide' => ['mailto:'];
        yield 'espace' => ['/une offre'];
        yield 'antislash' => ['/offre\x'];
        yield 'caractère de contrôle' => ["/offre\x01"];
        yield 'retour à la ligne' => ["/offre\nx"];
        yield 'data' => ['data:text/html,x'];
    }

    #[DataProvider('refusedHrefs')]
    public function testHrefIsRefused(string $href): void
    {
        $this->assertViolations([['field' => 'blocks[0].button.href', 'message' => 'Lien invalide : utilisez un chemin du site (/…), une adresse https:// ou mailto:.']], [self::with(self::fullBlock('cta'), ['button', 'href'], $href)]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function acceptedHrefs(): iterable
    {
        yield 'chemin' => ['/offre'];
        yield 'racine' => ['/'];
        yield 'ancre' => ['#preuve'];
        yield 'https' => ['https://github.com/ArchiLAN-dev'];
        yield 'https majuscule' => ['HTTPS://archilan.fr'];
        yield 'mailto' => ['mailto:jean.marius@dyosis.com'];
        yield 'espaces autour' => ['  /offre  '];
    }

    #[DataProvider('acceptedHrefs')]
    public function testHrefIsAccepted(string $href): void
    {
        $blocks = Blocks::fromArray([self::with(self::fullBlock('cta'), ['button', 'href'], $href)]);

        self::assertSame([], $blocks->violations());
        self::assertSame(trim($href), self::at($blocks->toArray(), [0, 'button', 'href']));
    }

    public function testStepsWithoutItemsNeedAtLeastOne(): void
    {
        $this->assertViolations([['field' => 'blocks[0].items', 'message' => 'Au moins un élément.']], [self::with(self::fullBlock('steps'), ['items'], [])]);
    }

    public function testSeventhStepIsRefused(): void
    {
        $item = ['label' => null, 'title' => 'Étape', 'text' => 'Texte'];
        $steps = self::with(self::fullBlock('steps'), ['items'], array_fill(0, 6, $item));
        $this->assertViolations([], [$steps]);

        $steps = self::with($steps, ['items', 6], $item);
        $this->assertViolations([['field' => 'blocks[0].items', 'message' => '6 éléments maximum.']], [$steps]);
    }

    public function testViolationPathNamesBlockItemAndField(): void
    {
        $this->assertViolations([['field' => 'blocks[1].items[0].title', 'message' => self::REQUIRED]], [self::fullBlock('hero'), self::with(self::fullBlock('steps'), ['items', 0, 'title'], '   ')]);
    }

    /**
     * @return iterable<string, array{string, list<int|string>, string, int}>
     */
    public static function lengthLimits(): iterable
    {
        yield 'hero eyebrow' => ['hero', ['eyebrow'], 'eyebrow', 80];
        yield 'hero title' => ['hero', ['title'], 'title', 160];
        yield 'hero lead' => ['hero', ['lead'], 'lead', 400];
        yield 'hero primaryCta label' => ['hero', ['primaryCta', 'label'], 'primaryCta.label', 40];
        yield 'hero secondaryCta label' => ['hero', ['secondaryCta', 'label'], 'secondaryCta.label', 40];
        yield 'hero portrait alt' => ['hero', ['portrait', 'alt'], 'portrait.alt', 200];
        yield 'hero bio' => ['hero', ['bio'], 'bio', 300];
        yield 'rich_text title' => ['rich_text', ['title'], 'title', 120];
        yield 'rich_text body' => ['rich_text', ['body'], 'body', 20_000];
        yield 'steps title' => ['steps', ['title'], 'title', 120];
        yield 'steps label' => ['steps', ['items', 0, 'label'], 'items[0].label', 40];
        yield 'steps item title' => ['steps', ['items', 0, 'title'], 'items[0].title', 120];
        yield 'steps item text' => ['steps', ['items', 0, 'text'], 'items[0].text', 400];
        yield 'case eyebrow' => ['case_study_highlight', ['eyebrow'], 'eyebrow', 40];
        yield 'case title' => ['case_study_highlight', ['title'], 'title', 120];
        yield 'case intro' => ['case_study_highlight', ['intro'], 'intro', 1_000];
        yield 'case quote' => ['case_study_highlight', ['quote'], 'quote', 300];
        yield 'case checklist title' => ['case_study_highlight', ['checklist', 'title'], 'checklist.title', 80];
        yield 'case checklist item' => ['case_study_highlight', ['checklist', 'items', 0], 'checklist.items[0]', 120];
        yield 'case checklist footnote' => ['case_study_highlight', ['checklist', 'footnote'], 'checklist.footnote', 200];
        yield 'case link label' => ['case_study_highlight', ['links', 0, 'label'], 'links[0].label', 40];
        yield 'checklist title' => ['checklist', ['title'], 'title', 80];
        yield 'checklist item' => ['checklist', ['items', 1], 'items[1]', 120];
        yield 'checklist footnote' => ['checklist', ['footnote'], 'footnote', 200];
        yield 'references title' => ['references', ['title'], 'title', 120];
        yield 'references period' => ['references', ['items', 0, 'period'], 'items[0].period', 40];
        yield 'references item title' => ['references', ['items', 0, 'title'], 'items[0].title', 80];
        yield 'references item text' => ['references', ['items', 0, 'text'], 'items[0].text', 300];
        yield 'references footnote' => ['references', ['footnote'], 'footnote', 200];
        yield 'reviews title' => ['reviews', ['title'], 'title', 120];
        yield 'faq title' => ['faq', ['title'], 'title', 120];
        yield 'faq question' => ['faq', ['items', 0, 'question'], 'items[0].question', 200];
        yield 'faq answer' => ['faq', ['items', 0, 'answer'], 'items[0].answer', 2_000];
        yield 'cta title' => ['cta', ['title'], 'title', 120];
        yield 'cta text' => ['cta', ['text'], 'text', 600];
        yield 'cta button label' => ['cta', ['button', 'label'], 'button.label', 40];
        yield 'cta secondary label' => ['cta', ['secondary', 'label'], 'secondary.label', 40];
        yield 'key_figures eyebrow' => ['key_figures', ['eyebrow'], 'eyebrow', 40];
        yield 'key_figures title' => ['key_figures', ['title'], 'title', 120];
        yield 'key_figures unit' => ['key_figures', ['items', 0, 'unit'], 'items[0].unit', 8];
        yield 'key_figures label' => ['key_figures', ['items', 0, 'label'], 'items[0].label', 80];
        yield 'key_figures footnote' => ['key_figures', ['footnote'], 'footnote', 200];
    }

    /**
     * @param list<int|string> $path
     */
    #[DataProvider('lengthLimits')]
    public function testLengthLimit(string $type, array $path, string $field, int $max): void
    {
        $block = self::fullBlock($type);
        $this->assertViolations([], [self::with($block, $path, str_repeat('é', $max))]);
        $this->assertViolations([['field' => 'blocks[0].' . $field, 'message' => number_format($max, 0, '', "\u{00A0}") . ' caractères maximum.']], [self::with($block, $path, str_repeat('é', $max + 1))]);
    }

    /**
     * @return iterable<string, array{string, list<int|string>, string}>
     */
    public static function hrefLimits(): iterable
    {
        yield 'hero primaryCta' => ['hero', ['primaryCta', 'href'], 'primaryCta.href'];
        yield 'hero secondaryCta' => ['hero', ['secondaryCta', 'href'], 'secondaryCta.href'];
        yield 'case link' => ['case_study_highlight', ['links', 0, 'href'], 'links[0].href'];
        yield 'cta button' => ['cta', ['button', 'href'], 'button.href'];
        yield 'cta secondary' => ['cta', ['secondary', 'href'], 'secondary.href'];
    }

    /**
     * @param list<int|string> $path
     */
    #[DataProvider('hrefLimits')]
    public function testHrefLengthLimit(string $type, array $path, string $field): void
    {
        $block = self::fullBlock($type);
        $this->assertViolations([], [self::with($block, $path, '/' . str_repeat('a', 499))]);
        $this->assertViolations([['field' => 'blocks[0].' . $field, 'message' => '500 caractères maximum.']], [self::with($block, $path, '/' . str_repeat('a', 500))]);
    }

    public function testThousandsAreSeparatedByANonBreakingSpace(): void
    {
        self::assertSame(
            "20\u{00A0}000 caractères maximum.",
            $this->violations([self::with(self::fullBlock('rich_text'), ['body'], str_repeat('a', 20_001))])[0]['message'],
        );
    }

    /**
     * @return iterable<string, array{string, list<int|string>, string}>
     */
    public static function requiredFields(): iterable
    {
        yield 'hero title' => ['hero', ['title'], 'title'];
        yield 'hero lead' => ['hero', ['lead'], 'lead'];
        yield 'hero primaryCta label' => ['hero', ['primaryCta', 'label'], 'primaryCta.label'];
        yield 'hero primaryCta href' => ['hero', ['primaryCta', 'href'], 'primaryCta.href'];
        yield 'hero secondaryCta label' => ['hero', ['secondaryCta', 'label'], 'secondaryCta.label'];
        yield 'hero secondaryCta href' => ['hero', ['secondaryCta', 'href'], 'secondaryCta.href'];
        yield 'hero portrait media' => ['hero', ['portrait', 'mediaId'], 'portrait.mediaId'];
        yield 'hero portrait alt' => ['hero', ['portrait', 'alt'], 'portrait.alt'];
        yield 'rich_text body' => ['rich_text', ['body'], 'body'];
        yield 'steps title' => ['steps', ['title'], 'title'];
        yield 'steps item title' => ['steps', ['items', 0, 'title'], 'items[0].title'];
        yield 'steps item text' => ['steps', ['items', 0, 'text'], 'items[0].text'];
        yield 'case study' => ['case_study_highlight', ['caseStudyId'], 'caseStudyId'];
        yield 'case checklist title' => ['case_study_highlight', ['checklist', 'title'], 'checklist.title'];
        yield 'case checklist item' => ['case_study_highlight', ['checklist', 'items', 0], 'checklist.items[0]'];
        yield 'case link label' => ['case_study_highlight', ['links', 0, 'label'], 'links[0].label'];
        yield 'case link href' => ['case_study_highlight', ['links', 0, 'href'], 'links[0].href'];
        yield 'checklist title' => ['checklist', ['title'], 'title'];
        yield 'checklist item' => ['checklist', ['items', 1], 'items[1]'];
        yield 'references title' => ['references', ['title'], 'title'];
        yield 'references item title' => ['references', ['items', 0, 'title'], 'items[0].title'];
        yield 'references item text' => ['references', ['items', 0, 'text'], 'items[0].text'];
        yield 'reviews title' => ['reviews', ['title'], 'title'];
        yield 'faq title' => ['faq', ['title'], 'title'];
        yield 'faq question' => ['faq', ['items', 0, 'question'], 'items[0].question'];
        yield 'faq answer' => ['faq', ['items', 0, 'answer'], 'items[0].answer'];
        yield 'cta title' => ['cta', ['title'], 'title'];
        yield 'cta button label' => ['cta', ['button', 'label'], 'button.label'];
        yield 'cta button href' => ['cta', ['button', 'href'], 'button.href'];
        yield 'cta secondary label' => ['cta', ['secondary', 'label'], 'secondary.label'];
        yield 'cta secondary href' => ['cta', ['secondary', 'href'], 'secondary.href'];
        yield 'key_figures label' => ['key_figures', ['items', 0, 'label'], 'items[0].label'];
    }

    /**
     * @param list<int|string> $path
     */
    #[DataProvider('requiredFields')]
    public function testRequiredFieldEmptyAfterTrim(string $type, array $path, string $field): void
    {
        $expected = [['field' => 'blocks[0].' . $field, 'message' => self::REQUIRED]];
        $this->assertViolations($expected, [self::with(self::fullBlock($type), $path, " \t ")]);
        $this->assertViolations($expected, [self::with(self::fullBlock($type), $path, 42)]);
        if (\is_string($path[\count($path) - 1] ?? null)) {
            $this->assertViolations($expected, [self::with(self::fullBlock($type), $path, null, true)]);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function requiredLinks(): iterable
    {
        yield 'hero' => ['hero', 'primaryCta'];
        yield 'cta' => ['cta', 'button'];
    }

    #[DataProvider('requiredLinks')]
    public function testMissingRequiredLinkIsRequired(string $type, string $key): void
    {
        $expected = [
            ['field' => \sprintf('blocks[0].%s.label', $key), 'message' => self::REQUIRED],
            ['field' => \sprintf('blocks[0].%s.href', $key), 'message' => self::REQUIRED],
        ];

        $this->assertViolations($expected, [self::with(self::fullBlock($type), [$key], null, true)]);
        $this->assertViolations($expected, [self::with(self::fullBlock($type), [$key], 'pas un lien')]);
    }

    /**
     * @return iterable<string, array{string, list<int|string>}>
     */
    public static function optionalFields(): iterable
    {
        yield 'hero eyebrow' => ['hero', ['eyebrow']];
        yield 'hero secondaryCta' => ['hero', ['secondaryCta']];
        yield 'hero portrait' => ['hero', ['portrait']];
        yield 'hero bio' => ['hero', ['bio']];
        yield 'rich_text title' => ['rich_text', ['title']];
        yield 'steps label' => ['steps', ['items', 0, 'label']];
        yield 'case eyebrow' => ['case_study_highlight', ['eyebrow']];
        yield 'case title' => ['case_study_highlight', ['title']];
        yield 'case intro' => ['case_study_highlight', ['intro']];
        yield 'case quote' => ['case_study_highlight', ['quote']];
        yield 'case checklist' => ['case_study_highlight', ['checklist']];
        yield 'case checklist footnote' => ['case_study_highlight', ['checklist', 'footnote']];
        yield 'checklist footnote' => ['checklist', ['footnote']];
        yield 'references period' => ['references', ['items', 0, 'period']];
        yield 'references case study' => ['references', ['items', 0, 'caseStudyId']];
        yield 'references footnote' => ['references', ['footnote']];
        yield 'cta text' => ['cta', ['text']];
        yield 'cta secondary' => ['cta', ['secondary']];
        yield 'key_figures eyebrow' => ['key_figures', ['eyebrow']];
        yield 'key_figures title' => ['key_figures', ['title']];
        yield 'key_figures footnote' => ['key_figures', ['footnote']];
        yield 'key_figures unit' => ['key_figures', ['items', 0, 'unit']];
    }

    /**
     * @param list<int|string> $path
     */
    #[DataProvider('optionalFields')]
    public function testOptionalFieldIsNullWhenEmptyOrAbsent(string $type, array $path): void
    {
        foreach (['  ', null, 3] as $value) {
            $blocks = Blocks::fromArray([self::with(self::fullBlock($type), $path, $value)]);
            self::assertSame([], $blocks->violations());
            self::assertNull(self::at($blocks->toArray(), [0, ...$path]));
        }

        $blocks = Blocks::fromArray([self::with(self::fullBlock($type), $path, null, true)]);
        self::assertSame([], $blocks->violations());
        self::assertNull(self::at($blocks->toArray(), [0, ...$path]));
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function blankOptionalObjects(): iterable
    {
        yield 'hero secondaryCta' => ['hero', 'secondaryCta', ['label' => ' ', 'href' => '']];
        yield 'hero portrait' => ['hero', 'portrait', ['mediaId' => '', 'alt' => ' ']];
        yield 'case checklist' => ['case_study_highlight', 'checklist', ['title' => ' ', 'items' => [], 'footnote' => '']];
        yield 'cta secondary' => ['cta', 'secondary', ['label' => '', 'href' => ' ']];
    }

    /**
     * @param array<string, mixed> $blank
     */
    #[DataProvider('blankOptionalObjects')]
    public function testBlankOptionalObjectIsNull(string $type, string $key, array $blank): void
    {
        $blocks = Blocks::fromArray([self::with(self::fullBlock($type), [$key], $blank)]);

        self::assertSame([], $blocks->violations());
        self::assertNull(self::at($blocks->toArray(), [0, $key]));
    }

    public function testChecklistWithOnlyItemsIsKept(): void
    {
        $blocks = Blocks::fromArray([self::with(self::fullBlock('case_study_highlight'), ['checklist'], ['items' => ['Tests']])]);

        self::assertSame(['title' => '', 'items' => ['Tests'], 'footnote' => null], self::at($blocks->toArray(), [0, 'checklist']));
        self::assertSame([['field' => 'blocks[0].checklist.title', 'message' => self::REQUIRED]], $blocks->violations());
    }

    public function testChecklistWithOnlyFootnoteIsKept(): void
    {
        $blocks = Blocks::fromArray([self::with(self::fullBlock('case_study_highlight'), ['checklist'], ['footnote' => 'Note'])]);

        self::assertSame(
            [['field' => 'blocks[0].checklist.title', 'message' => self::REQUIRED], ['field' => 'blocks[0].checklist.items', 'message' => 'Au moins un élément.']],
            $blocks->violations(),
        );
    }

    /**
     * @return iterable<string, array{string, list<int|string>, int, int, mixed}>
     */
    public static function countLimits(): iterable
    {
        yield 'steps items' => ['steps', ['items'], 1, 6, ['label' => null, 'title' => 'Étape', 'text' => 'Texte']];
        yield 'case checklist items' => ['case_study_highlight', ['checklist', 'items'], 1, 8, 'Point'];
        yield 'case links' => ['case_study_highlight', ['links'], 0, 3, ['label' => 'Lien', 'href' => '/offre']];
        yield 'checklist items' => ['checklist', ['items'], 1, 8, 'Point'];
        yield 'references items' => ['references', ['items'], 1, 4, ['period' => null, 'title' => 'Mission', 'text' => 'Texte', 'caseStudyId' => null]];
        yield 'faq items' => ['faq', ['items'], 1, 20, ['question' => 'Quoi ?', 'answer' => 'Ceci.']];
        yield 'key_figures items' => ['key_figures', ['items'], 2, 6, ['value' => 12, 'unit' => null, 'label' => 'Chiffre', 'approximate' => false]];
    }

    /**
     * @param list<int|string> $path
     */
    #[DataProvider('countLimits')]
    public function testCountLimit(string $type, array $path, int $min, int $max, mixed $item): void
    {
        $field = 'blocks[0].' . implode('.', $path);
        $block = self::fullBlock($type);

        $full = Blocks::fromArray([self::with($block, $path, array_fill(0, $max, $item))]);
        self::assertSame([], $full->violations());
        self::assertSame(array_fill(0, $max, $item), self::at($full->toArray(), [0, ...$path]));

        $this->assertViolations([['field' => $field, 'message' => \sprintf('%d éléments maximum.', $max)]], [self::with($block, $path, array_fill(0, $max + 1, $item))]);

        $tooFew = [['field' => $field, 'message' => $min > 1 ? \sprintf('Au moins %d éléments.', $min) : 'Au moins un élément.']];
        $none = 0 === $min ? [] : $tooFew;
        $this->assertViolations($none, [self::with($block, $path, [])]);
        $this->assertViolations($none, [self::with($block, $path, 'pas une liste')]);
        if ($min > 1) {
            $this->assertViolations($tooFew, [self::with($block, $path, array_fill(0, $min - 1, $item))]);
        }
        $this->assertViolations([], [self::with($block, $path, array_fill(0, max($min, 1), $item))]);
    }

    public function testKeyFigureValueMustBeANumber(): void
    {
        $block = self::fullBlock('key_figures');
        $field = 'blocks[0].items[0].value';

        foreach (['beaucoup', '12', null, true] as $value) {
            $this->assertViolations([['field' => $field, 'message' => self::REQUIRED]], [self::with($block, ['items', 0, 'value'], $value)]);
        }
        $this->assertViolations([['field' => $field, 'message' => self::REQUIRED]], [self::with($block, ['items', 0, 'value'], null, true)]);
        $this->assertViolations([['field' => $field, 'message' => '2 décimales maximum.']], [self::with($block, ['items', 0, 'value'], 1.234)]);

        $blocks = Blocks::fromArray([self::with($block, ['items', 0, 'value'], 12.0)]);
        self::assertSame([], $blocks->violations());
        self::assertSame(12, self::at($blocks->toArray(), [0, 'items', 0, 'value']));
    }

    public function testKeyFigureApproximateIsTrueOnlyWhenTrue(): void
    {
        foreach ([1, 'true', null] as $value) {
            $blocks = Blocks::fromArray([self::with(self::fullBlock('key_figures'), ['items', 1, 'approximate'], $value)]);
            self::assertFalse(self::at($blocks->toArray(), [0, 'items', 1, 'approximate']));
        }
    }

    public function testListsGivenAsObjectsKeepTheirValuesInOrder(): void
    {
        $blocks = Blocks::fromArray([self::with(self::fullBlock('checklist'), ['items'], ['b' => 'Un', 'a' => 'Deux'])]);

        self::assertSame(['Un', 'Deux'], self::at($blocks->toArray(), [0, 'items']));
    }

    public function testMalformedItemsAreReportedAsRequired(): void
    {
        $this->assertViolations([
            ['field' => 'blocks[0].items[0].question', 'message' => self::REQUIRED],
            ['field' => 'blocks[0].items[0].answer', 'message' => self::REQUIRED],
        ], [self::with(self::fullBlock('faq'), ['items', 0], 'pas un objet')]);
    }

    public function testReviewsMaxIsBetweenOneAndSix(): void
    {
        $reviews = self::fullBlock('reviews');
        foreach ([1, 6] as $max) {
            $this->assertViolations([], [self::with($reviews, ['max'], $max)]);
        }
        $this->assertViolations([['field' => 'blocks[0].max', 'message' => '6 éléments maximum.']], [self::with($reviews, ['max'], 7)]);
        foreach ([0, -1, '3', null] as $max) {
            $this->assertViolations([['field' => 'blocks[0].max', 'message' => 'Au moins un élément.']], [self::with($reviews, ['max'], $max)]);
        }
    }

    public function testFlagsAreTrueOnlyWhenTrue(): void
    {
        foreach ([['steps', 'numbered'], ['cta', 'showAvailability']] as [$type, $flag]) {
            foreach ([false, 1, 'true', null] as $value) {
                $blocks = Blocks::fromArray([self::with(self::fullBlock($type), [$flag], $value)]);
                self::assertFalse(self::at($blocks->toArray(), [0, $flag]));
            }
            self::assertTrue(self::at(Blocks::fromArray([self::fullBlock($type)])->toArray(), [0, $flag]));
        }
    }

    public function testTextsAreTrimmed(): void
    {
        $blocks = Blocks::fromArray([
            self::with(self::with(self::fullBlock('hero'), ['title'], "  Titre \n"), ['primaryCta', 'label'], ' Voir '),
            self::with(self::fullBlock('checklist'), ['items', 0], '  Un  '),
        ]);

        self::assertSame('Titre', self::at($blocks->toArray(), [0, 'title']));
        self::assertSame('Voir', self::at($blocks->toArray(), [0, 'primaryCta', 'label']));
        self::assertSame('Un', self::at($blocks->toArray(), [1, 'items', 0]));
    }

    public function testMarkdownFieldsListEveryMarkdownTextWithItsLimit(): void
    {
        self::assertSame(
            [
                ['field' => 'blocks[0].bio', 'markdown' => "Président d'[ArchiLAN](https://archilan.fr).", 'maxLength' => 300],
                ['field' => 'blocks[1].body', 'markdown' => 'Du **texte**.', 'maxLength' => 20_000],
                ['field' => 'blocks[3].intro', 'markdown' => 'Une *intro*.', 'maxLength' => 1_000],
                ['field' => 'blocks[7].items[0].answer', 'markdown' => 'Ceci.', 'maxLength' => 2_000],
                ['field' => 'blocks[8].text', 'markdown' => 'Un *texte*.', 'maxLength' => 600],
            ],
            Blocks::fromArray(self::fullBlocks())->markdownFields(),
        );
    }

    public function testMarkdownFieldsSkipAbsentOptionalTexts(): void
    {
        $blocks = Blocks::fromArray([
            self::with(self::fullBlock('hero'), ['bio'], null),
            self::with(self::fullBlock('case_study_highlight'), ['intro'], ''),
            self::with(self::fullBlock('cta'), ['text'], null),
            self::with(self::fullBlock('faq'), ['items', 1], ['question' => 'Et ?', 'answer' => 'Cela.']),
        ]);

        self::assertSame(
            [
                ['field' => 'blocks[3].items[0].answer', 'markdown' => 'Ceci.', 'maxLength' => 2_000],
                ['field' => 'blocks[3].items[1].answer', 'markdown' => 'Cela.', 'maxLength' => 2_000],
            ],
            $blocks->markdownFields(),
        );
    }

    public function testChangedIdsReportAddedRemovedChangedAndMovedBlocks(): void
    {
        $old = Blocks::fromArray([self::richText(1), self::richText(2), self::richText(3), self::richText(4)]);

        self::assertSame([], $old->changedIds($old));
        self::assertSame(
            [self::id(2), self::id(5)],
            $old->changedIds(Blocks::fromArray([self::richText(1), self::richText(3), self::richText(4), self::richText(5)])),
        );
        self::assertSame(
            [self::id(3)],
            $old->changedIds(Blocks::fromArray([self::richText(1), self::richText(2), self::richText(3, 'Autre'), self::richText(4)])),
        );
        self::assertSame(
            [self::id(1)],
            $old->changedIds(Blocks::fromArray([self::richText(2), self::richText(3), self::richText(4), self::richText(1)])),
        );
        self::assertSame(
            [self::id(4)],
            $old->changedIds(Blocks::fromArray([self::richText(4), self::richText(1), self::richText(2), self::richText(3)])),
        );
        self::assertSame(
            [self::id(2)],
            $old->changedIds(Blocks::fromArray([self::richText(1), self::richText(3), self::richText(2), self::richText(4)])),
        );
    }
}
