<?php

declare(strict_types=1);

namespace App\Tests\Unit\Blog\Domain;

use App\Blog\Domain\InvalidArticle;
use App\Blog\Domain\Slug;
use PHPUnit\Framework\TestCase;

final class SlugTest extends TestCase
{
    public function testFromTitleRemovesAccentsAndPunctuation(): void
    {
        self::assertSame(
            'l-ia-ecrit-l-architecte-decide',
            Slug::fromTitle("L'IA écrit, l'architecte décide !")->value,
        );
    }

    public function testFromTitleTransliteratesLigaturesAndLatinOne(): void
    {
        self::assertSame('coeur-et-ae-ss-naif', Slug::fromTitle('CŒUR et Æ ß naïf')->value);
        self::assertSame('aaaaaa-c-eeee-iiii-n-oooooo-uuuu-yy', Slug::fromTitle('àáâãäå ç èéêë ìíîï ñ òóôõöø ùúûü ýÿ')->value);
    }

    public function testFromTitleMergesAndTrimsDashes(): void
    {
        self::assertSame('a-b-c', Slug::fromTitle('  --a   b__c--  ')->value);
    }

    public function testFromTitleLongerThanLimitIsCutWithoutTrailingDash(): void
    {
        $slug = Slug::fromTitle(str_repeat('abcdefghi ', 15));

        self::assertLessThanOrEqual(100, \strlen($slug->value));
        self::assertStringEndsNotWith('-', $slug->value);
    }

    public function testFromTitleCutsAtExactlyOneHundredCharacters(): void
    {
        self::assertSame(str_repeat('a', 100), Slug::fromTitle(str_repeat('a', 150))->value);
        // Coupe tombant sur un tiret : il est retiré.
        self::assertSame(str_repeat('a', 99), Slug::fromTitle(str_repeat('a', 99) . ' bbb')->value);
    }

    public function testFromTitleWithoutUsableCharactersIsRefused(): void
    {
        try {
            Slug::fromTitle('!!!');
            self::fail('InvalidArticle attendue.');
        } catch (InvalidArticle $e) {
            self::assertSame(
                [['field' => 'slug', 'message' => 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.']],
                $e->violations,
            );
        }
    }

    public function testFromStringRefusesBadFormat(): void
    {
        foreach (['Bad_Slug', '', '-a', 'a-', 'a--b', 'é'] as $bad) {
            try {
                Slug::fromString($bad);
                self::fail(\sprintf('"%s" aurait dû être refusé.', $bad));
            } catch (InvalidArticle $e) {
                self::assertSame('slug', $e->violations[0]['field']);
                self::assertSame(
                    'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.',
                    $e->violations[0]['message'],
                );
            }
        }
    }

    public function testFromStringLimitIsOneHundred(): void
    {
        self::assertSame(100, \strlen(Slug::fromString(str_repeat('a', 100))->value));

        try {
            Slug::fromString(str_repeat('a', 101));
            self::fail('InvalidArticle attendue.');
        } catch (InvalidArticle $e) {
            self::assertSame('100 caractères maximum.', $e->violations[0]['message']);
        }
    }

    public function testEquals(): void
    {
        self::assertTrue(Slug::fromString('a-b')->equals(Slug::fromString('a-b')));
        self::assertFalse(Slug::fromString('a-b')->equals(Slug::fromString('a-c')));
    }
}
