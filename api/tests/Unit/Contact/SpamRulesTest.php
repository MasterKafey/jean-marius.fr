<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contact;

use App\Contact\Domain\SpamRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SpamRulesTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function markup(): iterable
    {
        yield 'lien HTML' => ['<a href="x">'];
        yield 'balise fermante' => ['</b>'];
        yield 'BBCode url' => ['[URL=x]'];
        yield 'BBCode link' => ['voir [link]x[/link]'];
        yield 'balise après une espace' => ['Bonjour <script>alert(1)</script>'];
        yield 'balise en début de ligne' => ["Bonjour\n<img src=x>"];
        yield 'balise après une ponctuation' => ['Bonjour.<b>gras</b>'];
        yield 'majuscules' => ['<A HREF="x">'];
    }

    #[DataProvider('markup')]
    public function testMarkupInMessageOrSubjectIsDetected(string $text): void
    {
        self::assertTrue(SpamRules::hasMarkup('Un projet', $text));
        self::assertTrue(SpamRules::hasMarkup($text, 'Bonjour Jean.'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function noMarkup(): iterable
    {
        yield 'comparaison espacée' => ['3 < 4'];
        yield 'comparaison collée' => ['a<b'];
        yield 'comparaison collée, lettre accentuée' => ['é<b'];
        yield 'chiffre collé' => ['2<x et 5>3'];
        yield 'crochets ordinaires' => ['[note] voir plus bas'];
        yield 'texte simple' => ['Bonjour Jean, un projet.'];
        yield 'chevron final' => ['fin <'];
        yield 'chevron suivi d\'un chiffre' => ['<3 merci'];
    }

    #[DataProvider('noMarkup')]
    public function testOrdinaryTextIsNotMarkup(string $text): void
    {
        self::assertFalse(SpamRules::hasMarkup('Un projet', $text));
        self::assertFalse(SpamRules::hasMarkup($text, 'Bonjour Jean.'));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function links(): iterable
    {
        yield 'aucune URL' => ['Bonjour Jean.', false];
        yield 'une URL' => ['Mon site : https://a.example', false];
        yield 'une URL en www' => ['Mon site : www.a.example', false];
        yield 'une URL https et www à la fois' => ['Mon site : https://www.a.example/page', false];
        yield 'deux URL' => ['https://a.example et www.b.example', true];
        yield 'deux URL http, majuscules' => ['HTTP://a.example puis WWW.b.example', true];
        yield 'trois URL' => ['https://a.example https://b.example https://c.example', true];
    }

    #[DataProvider('links')]
    public function testTwoLinksOrMoreAreTooMany(string $message, bool $expected): void
    {
        self::assertSame($expected, SpamRules::hasTooManyLinks($message));
    }
}
