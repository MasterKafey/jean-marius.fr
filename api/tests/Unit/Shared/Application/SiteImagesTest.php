<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application;

use App\Shared\Application\MediaCatalog;
use App\Shared\Application\SiteImages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SiteImagesTest extends TestCase
{
    private const string OWN = '/media/0123456789abcdef0123456789abcdef.png';
    private const int MAX = 100_000;

    /** @var list<string> URL demandées au catalogue */
    private array $asked = [];

    public function testForeignAndUnknownImagesAreViolationsOfTheField(): void
    {
        $markdown = \sprintf('![a](%s) ![b](https://example.com/b.png) ![c](/media/%s.png)', self::OWN, str_repeat('f', 32));

        self::assertSame([
            ['field' => 'body', 'message' => SiteImages::FOREIGN_IMAGE],
            ['field' => 'body', 'message' => SiteImages::FOREIGN_IMAGE],
        ], $this->siteImages()->violations('body', $markdown, self::MAX));
        self::assertSame([self::OWN, 'https://example.com/b.png', \sprintf('/media/%s.png', str_repeat('f', 32))], $this->asked);
    }

    public function testMarkdownAtTheMaximumIsChecked(): void
    {
        $markdown = str_pad('![b](https://example.com/b.png)', self::MAX, ' ');

        self::assertCount(1, $this->siteImages()->violations('body', $markdown, self::MAX));
    }

    /**
     * Au-delà du maximum, la longueur est déjà refusée : rien n'est analysé
     * (un corps démesuré ne doit pas occuper le serveur).
     */
    public function testOversizedMarkdownIsNotScanned(): void
    {
        $markdown = str_pad('![b](https://example.com/b.png)', self::MAX + 1, ' ');

        self::assertSame([], $this->siteImages()->violations('body', $markdown, self::MAX));
        self::assertSame([], $this->asked);
    }

    public function testMaximumCountsCharactersNotBytes(): void
    {
        $markdown = '![b](https://example.com/b.png)' . str_repeat('é', 10);

        self::assertCount(1, $this->siteImages()->violations('body', $markdown, mb_strlen($markdown)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function hostileBodies(): iterable
    {
        yield 'unclosed alts' => [str_repeat('![', intdiv(self::MAX, 2))];
        yield 'nested alts' => [str_repeat('![', intdiv(self::MAX, 4)) . str_repeat(']', intdiv(self::MAX, 4))];
        yield 'nested alts with a definition' => [str_repeat('![', intdiv(self::MAX, 4) - 10) . str_repeat(']', intdiv(self::MAX, 4) - 10) . "\n\n[a]: /b.png\n"];
        yield 'unmatched backtick runs' => [implode(' ', array_map(static fn(int $n): string => str_repeat('`', $n % 60 + 1), range(1, 3_000)))];
        yield 'single backticks' => [str_repeat('`a', intdiv(self::MAX, 2))];
        yield 'escaped backticks' => [str_repeat('\`', intdiv(self::MAX, 2))];
        yield 'inline images' => [str_repeat('![](a(', intdiv(self::MAX, 6))];
        yield 'references' => [str_repeat('![a][', intdiv(self::MAX, 5))];
        yield 'definition lines' => [str_repeat("[a\n", intdiv(self::MAX, 3))];
        yield 'fences' => [str_repeat("```\n", intdiv(self::MAX, 4))];
    }

    #[DataProvider('hostileBodies')]
    public function testHostileBodyAtTheMaximumIsScannedQuickly(string $body): void
    {
        $markdown = mb_substr(str_pad($body, self::MAX, '!['), 0, self::MAX);
        self::assertSame(self::MAX, mb_strlen($markdown));

        $start = hrtime(true);
        $this->siteImages()->violations('body', $markdown, self::MAX);
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertLessThan(1.0, $seconds, \sprintf('%.2f s', $seconds));
    }

    private function siteImages(): SiteImages
    {
        $asked = &$this->asked;

        return new SiteImages(new class ($asked) implements MediaCatalog {
            /** @param list<string> $asked */
            public function __construct(private array &$asked) {}

            public function exists(string $mediaId): bool
            {
                return false;
            }

            public function publicUrl(string $mediaId): ?string
            {
                return null;
            }

            public function existsAtPublicUrl(string $url): bool
            {
                $this->asked[] = $url;

                return '/media/0123456789abcdef0123456789abcdef.png' === $url;
            }
        });
    }
}
