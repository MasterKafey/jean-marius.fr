<?php

declare(strict_types=1);

namespace App\Shared\Domain\Markdown;

/**
 * Les images d'un texte Markdown (CommonMark), sans dépendance : il suffit de
 * savoir quelles URL d'image le rendu public recevrait.
 *
 * Formes reconnues : `![alt](url "titre")`, `![alt](<url>)`, et les
 * références `![alt][ref]`, `![ref][]`, `![ref]` résolues par une définition
 * `[ref]: url`. Les blocs de code clôturés et les code spans sont ignorés.
 * En cas de doute, la lecture penche vers « c'est une image » : une image de
 * trop est une alerte inutile, une image manquée échapperait au contrôle.
 */
final class MarkdownImages
{
    /** Caractère échappable par une barre oblique inverse (ponctuation ASCII). */
    private const string ESCAPED = '/\\\\([!-\/:-@\[-`{-~])/';

    /**
     * @return list<string> l'URL de chaque image, dans l'ordre du texte
     */
    public static function sources(string $markdown): array
    {
        $text = self::withoutCode(str_replace(["\r\n", "\r"], "\n", $markdown));
        $definitions = self::definitions($text);

        $sources = [];
        $length = \strlen($text);
        for ($i = 0; $i < $length - 1; ++$i) {
            if ('\\' === $text[$i]) {
                ++$i;

                continue;
            }
            if ('!' !== $text[$i] || '[' !== $text[$i + 1]) {
                continue;
            }
            $close = self::closingBracket($text, $i + 1);
            if (null === $close) {
                continue;
            }
            // Le parcours reprend juste après « ![ » : une image dans le texte alternatif compte aussi.
            $source = self::inlineSource($text, $close) ?? self::referenceSource($text, $i + 2, $close, $definitions);
            if (null !== $source) {
                $sources[] = $source;
            }
        }

        return $sources;
    }

    /** URL de `![alt](url)`, le crochet fermant de l'alt étant en $close. */
    private static function inlineSource(string $text, int $close): ?string
    {
        if ('(' !== ($text[$close + 1] ?? '')) {
            return null;
        }
        // Le motif accepte toujours une destination, vide au besoin.
        preg_match('/\G[ \t]*\n?[ \t]*(?:<([^<>\n]*)>|((?:\\\\.|\((?:\\\\.|[^\s()\\\\])*\)|[^\s()\\\\])*))/', $text, $match, 0, $close + 2);
        $angled = $match[1] ?? '';

        return self::unescape('' !== $angled ? $angled : $match[2] ?? '');
    }

    /**
     * URL de `![alt][ref]`, `![alt][]` ou `![alt]` d'après les définitions,
     * null si aucune ne correspond (le texte s'affiche alors tel quel).
     *
     * @param array<string, string> $definitions
     */
    private static function referenceSource(string $text, int $altStart, int $close, array $definitions): ?string
    {
        $labels = [];
        if ('[' === ($text[$close + 1] ?? '')) {
            $refClose = self::closingBracket($text, $close + 1);
            if (null !== $refClose) {
                $labels[] = substr($text, $close + 2, $refClose - $close - 2);
            }
        }
        $labels[] = substr($text, $altStart, $close - $altStart);

        foreach ($labels as $label) {
            $definition = $definitions[self::normalized($label)] ?? null;
            if (null !== $definition) {
                return $definition;
            }
        }

        return null;
    }

    /**
     * Position du crochet qui ferme celui ouvert en $open (crochets imbriqués
     * et échappés compris), null s'il n'y en a pas dans le paragraphe.
     */
    private static function closingBracket(string $text, int $open): ?int
    {
        $depth = 0;
        $length = \strlen($text);
        for ($i = $open; $i < $length; ++$i) {
            $char = $text[$i];
            if ('\\' === $char) {
                ++$i;
            } elseif ('[' === $char) {
                ++$depth;
            } elseif (']' === $char && 0 === --$depth) {
                return $i;
            } elseif ("\n" === $char && 1 === preg_match('/\G\n[ \t]*(\n|\z)/', $text, $m, 0, $i)) {
                return null;
            }
        }

        return null;
    }

    /**
     * Définitions `[ref]: url`, par étiquette normalisée ; la première l'emporte.
     *
     * @return array<string, string>
     */
    private static function definitions(string $text): array
    {
        preg_match_all('/^ {0,3}\[((?:\\\\.|[^\\\\\[\]])+)\]:[ \t]*\n?[ \t]*(?:<([^<>\n]*)>|(\S+))/m', $text, $matches, \PREG_SET_ORDER);

        $definitions = [];
        foreach ($matches as $match) {
            $label = self::normalized($match[1]);
            if ('' !== $label && !isset($definitions[$label])) {
                $angled = $match[2] ?? '';
                $definitions[$label] = self::unescape('' !== $angled ? $angled : $match[3] ?? '');
            }
        }

        return $definitions;
    }

    /** Étiquette comparable : casse repliée, espaces réduits. */
    private static function normalized(string $label): string
    {
        return mb_convert_case(trim((string) preg_replace('/\s+/u', ' ', $label)), \MB_CASE_FOLD, 'UTF-8');
    }

    private static function unescape(string $url): string
    {
        return (string) preg_replace(self::ESCAPED, '$1', $url);
    }

    /**
     * Le texte sans son code : blocs clôturés et code spans remplacés par des
     * espaces (les sauts de ligne restent, les positions aussi).
     */
    private static function withoutCode(string $text): string
    {
        $blocks = preg_split('/(\n[ \t]*\n)/', self::withoutFences($text), -1, \PREG_SPLIT_DELIM_CAPTURE);

        return implode('', array_map(self::withoutCodeSpans(...), false === $blocks ? [$text] : $blocks));
    }

    /** Blocs ``` ou ~~~ vidés ; un bloc non fermé court jusqu'à la fin. */
    private static function withoutFences(string $text): string
    {
        $lines = explode("\n", $text);
        $fence = null;
        foreach ($lines as $index => $line) {
            if (null === $fence) {
                if (1 === preg_match('/^ {0,3}(`{3,}(?=[^`]*$)|~{3,})/', $line, $match)) {
                    $fence = $match[1];
                    $lines[$index] = '';
                }

                continue;
            }
            if (1 === preg_match(\sprintf('/^ {0,3}%s{%d,}[ \t]*$/', preg_quote($fence[0], '/'), \strlen($fence)), $line)) {
                $fence = null;
            }
            $lines[$index] = '';
        }

        return implode("\n", $lines);
    }

    /**
     * Code spans d'un paragraphe vidés : une suite de n accents graves se ferme
     * sur la prochaine suite d'exactement n ; sans fermeture, elle est littérale.
     */
    private static function withoutCodeSpans(string $block): string
    {
        $length = \strlen($block);
        for ($i = 0; $i < $length; ++$i) {
            if ('\\' === $block[$i]) {
                ++$i;

                continue;
            }
            if ('`' !== $block[$i]) {
                continue;
            }
            $run = strspn($block, '`', $i);
            if (1 === preg_match(\sprintf('/(?<!`)`{%d}(?!`)/', $run), $block, $match, \PREG_OFFSET_CAPTURE, $i + $run)) {
                $end = $match[0][1] + $run;
                $block = substr_replace($block, (string) preg_replace('/[^\n]/', ' ', substr($block, $i, $end - $i)), $i, $end - $i);
                $i = $end - 1;
            } else {
                $i += $run - 1;
            }
        }

        return $block;
    }
}
