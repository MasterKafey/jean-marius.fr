<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Markdown;

use App\Shared\Domain\Markdown\MarkdownImages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MarkdownImagesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function images(): iterable
    {
        yield 'inline' => ['Avant ![Schéma](/media/a.png) après', ['/media/a.png']];
        yield 'inline with title' => ['![x](https://example.com/a.png "Un titre")', ['https://example.com/a.png']];
        yield 'inline with single-quoted title' => ["![x](/media/a.png 'titre')", ['/media/a.png']];
        yield 'angle brackets' => ['![x](<https://example.com/a b.png>)', ['https://example.com/a b.png']];
        yield 'destination on the next line' => ["![x](\n/media/a.png\n)", ['/media/a.png']];
        yield 'balanced parentheses in destination' => ['![x](https://example.com/a_(1).png)', ['https://example.com/a_(1).png']];
        yield 'escaped character in destination' => ['![x](/media/a\_b.png)', ['/media/a_b.png']];
        yield 'windows line endings' => ["![logo]\r\n\r\n[logo]: /media/a.png\r\n", ['/media/a.png']];
        yield 'escaped bracket in alt' => ['![a \] b](/media/a.png)', ['/media/a.png']];
        yield 'nested brackets in alt' => ['![a [b] c](/media/a.png)', ['/media/a.png']];
        yield 'image inside a link' => ['[![alt](https://example.com/a.png)](https://example.com)', ['https://example.com/a.png']];
        yield 'several' => ['![a](/1.png) et ![b](/2.png)', ['/1.png', '/2.png']];
        yield 'full reference' => ["![x][logo]\n\n[logo]: https://example.com/a.png", ['https://example.com/a.png']];
        yield 'full reference with title and case-insensitive label' => ["![x][Le  Logo]\n\n[le logo]: <https://example.com/a.png> \"t\"", ['https://example.com/a.png']];
        yield 'collapsed reference' => ["![logo][]\n\n[logo]: https://example.com/a.png", ['https://example.com/a.png']];
        yield 'shortcut reference' => ["![logo]\n\n[LOGO]: https://example.com/a.png", ['https://example.com/a.png']];
        yield 'definition before use, destination on the next line' => ["  [logo]:\n  https://example.com/a.png\n\n![logo]", ['https://example.com/a.png']];
        yield 'first definition wins' => ["![logo]\n\n[logo]: /media/a.png\n[logo]: https://example.com/a.png", ['/media/a.png']];
        yield 'undefined reference is text' => ['![logo] et ![x][rien]', []];
        yield 'plain link is not an image' => ['[x](https://example.com/a.png) et [y][ref]' . "\n\n[ref]: https://example.com/b.png", []];
        yield 'escaped bang is not an image' => ['\![x](https://example.com/a.png)', []];
        yield 'fenced block is ignored' => ["```md\n![x](https://example.com/a.png)\n```\n\n![y](/media/b.png)", ['/media/b.png']];
        yield 'tilde fence is ignored' => ["~~~\n![x](https://example.com/a.png)\n~~~", []];
        yield 'unclosed fence runs to the end' => ["```\n![x](https://example.com/a.png)", []];
        yield 'definition inside a fence is ignored' => ["![logo]\n\n```\n[logo]: https://example.com/a.png\n```", []];
        yield 'code span is ignored' => ['Écrire `![x](https://example.com/a.png)` puis ![y](/media/b.png)', ['/media/b.png']];
        yield 'double backtick code span is ignored' => ['``a ` ![x](https://example.com/a.png)`` ![y](/media/b.png)', ['/media/b.png']];
        yield 'unmatched backtick is literal' => ['a ` ![x](/media/a.png)', ['/media/a.png']];
        yield 'escape before an image' => ['\* ![x](/media/a.png)', ['/media/a.png']];
        yield 'escape before a code span' => ['\* `![x](https://example.com/a.png)` ![y](/media/b.png)', ['/media/b.png']];
        yield 'escaped backtick after an unmatched run' => ['``\`![x](https://example.com/a.png)`', ['https://example.com/a.png']];
        yield 'code span right after an unmatched run' => ['``a`![x](https://example.com/a.png)` ![y](/media/b.png)', ['/media/b.png']];
        yield 'unclosed alt then an image' => ['![ouvert ![x](/media/a.png)', ['/media/a.png']];
        yield 'alt cannot cross a blank line' => ["![a\n\nb](/media/a.png)", []];
        yield 'empty destination' => ['![x]()', ['']];
        yield 'no image' => ['# Titre' . "\n\nDu texte.", []];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('images')]
    public function testSourcesFindsEveryImage(string $markdown, array $expected): void
    {
        self::assertSame($expected, MarkdownImages::sources($markdown));
    }
}
