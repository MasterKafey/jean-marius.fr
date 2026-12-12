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
        yield 'image' => ['<img src=x>'];
        yield 'saut de ligne autofermant' => ['<br/>'];
        yield 'saut de ligne collé à un mot' => ['ligne<br/>suite'];
        yield 'balise fermante collée' => ['gras</b>'];
        yield 'lien mailto' => ['<a href="mailto:jean@example.com">écrire</a>'];
        yield 'adresse puis vraie balise' => ['Jean <jean@example.com> <script>x</script>'];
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
        yield 'expéditeur entre chevrons' => ['Jean <jean@example.com>'];
        yield 'adresse seule entre chevrons' => ['Écrivez à <contact@societe.example> svp'];
        yield 'adresse en début de ligne' => ["Bonjour,\n<contact@societe.example>"];
    }

    public function testAddressInAngleBracketsWithTwoLinksIsStillQuarantinedByTheLinksRule(): void
    {
        $message = 'Jean <jean@example.com> : https://a.example et www.b.example';

        self::assertFalse(SpamRules::hasMarkup('Un projet', $message));
        self::assertTrue(SpamRules::hasTooManyLinks($message));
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
        yield 'www collé à un mot' => ['awww.x et https://a.example', false];
        yield 'www dans une adresse e-mail' => ['user@www.example.com et https://a.example', false];
        yield 'www après un point' => ['x.www.example.com et https://a.example', false];
        yield 'www en début de ligne' => ["Bonjour\nwww.a.example et https://b.example", true];
        yield 'www en début de texte' => ['www.a.example et https://b.example', true];
        yield 'www après une parenthèse' => ['(www.a.example) et https://b.example', true];
    }

    #[DataProvider('links')]
    public function testTwoLinksOrMoreAreTooMany(string $message, bool $expected): void
    {
        self::assertSame($expected, SpamRules::hasTooManyLinks($message));
    }
}
