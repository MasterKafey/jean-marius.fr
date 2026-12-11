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

    /** Une étiquette de référence compte au plus 999 caractères. */
    private const int LABEL_MAX_BYTES = 999 * 4;

    /**
     * @return list<string> l'URL de chaque image, dans l'ordre du texte
     */
    public static function sources(string $markdown): array
    {
        $text = self::withoutCode(str_replace(["\r\n", "\r"], "\n", $markdown));
        $definitions = self::definitions($text);
        $brackets = self::bracketPairs($text);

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
            $close = $brackets[$i + 1] ?? null;
            if (null === $close) {
                continue;
            }
            // Le parcours reprend juste après « ![ » : une image dans le texte alternatif compte aussi.
            $source = self::inlineSource($text, $close) ?? self::referenceSource($text, $i + 2, $close, $brackets, $definitions);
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
     * @param array<int, int>       $brackets
     * @param array<string, string> $definitions
     */
    private static function referenceSource(string $text, int $altStart, int $close, array $brackets, array $definitions): ?string
    {
        if ([] === $definitions) {
            return null;
        }
        $labels = [];
        $refClose = $brackets[$close + 1] ?? null;
        if (null !== $refClose) {
            $labels[] = [$close + 2, $refClose];
        }
        $labels[] = [$altStart, $close];

        foreach ($labels as [$start, $end]) {
            // Au-delà, ce n'est plus une étiquette (999 caractères, 4 octets chacun au plus) :
            // les alts imbriqués ne coûtent pas une normalisation chacun.
            if ($end - $start > self::LABEL_MAX_BYTES) {
                continue;
            }
            $definition = $definitions[self::normalized(substr($text, $start, $end - $start))] ?? null;
            if (null !== $definition) {
                return $definition;
            }
        }

        return null;
    }

    /**
     * Crochet fermant de chaque crochet ouvrant (imbrications et échappements
     * compris), en un seul passage ; un crochet resté ouvert à la fin d'un
     * paragraphe n'a pas de fermant.
     *
     * @return array<int, int>
     */
    private static function bracketPairs(string $text): array
    {
        $pairs = [];
        $open = [];
        $length = \strlen($text);
        for ($i = 0; $i < $length; ++$i) {
            $char = $text[$i];
            if ('\\' === $char) {
                ++$i;
            } elseif ('[' === $char) {
                $open[] = $i;
            } elseif (']' === $char && [] !== $open) {
                $pairs[array_pop($open)] = $i;
            } elseif ("\n" === $char && 1 === preg_match('/\G\n[ \t]*(\n|\z)/', $text, $m, 0, $i)) {
                $open = [];
            }
        }

        return $pairs;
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
     * Linéaire : les suites sont indexées par longueur une fois, et chaque
     * recherche de fermeture reprend là où la précédente s'est arrêtée.
     */
    private static function withoutCodeSpans(string $block): string
    {
        preg_match_all('/`+/', $block, $runs, \PREG_OFFSET_CAPTURE);
        /** @var array<int, list<int>> $runsByLength début de chaque suite, par longueur */
        $runsByLength = [];
        foreach ($runs[0] as [$run, $offset]) {
            $runsByLength[\strlen($run)][] = $offset;
        }
        /** @var array<int, int> $cursors prochaine suite à examiner, par longueur */
        $cursors = [];

        $result = '';
        $copied = 0;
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
            $closer = self::nextRun($runsByLength[$run] ?? [], $cursors[$run], $i + $run);
            if (null === $closer) {
                $i += $run - 1;

                continue;
            }
            $end = $closer + $run;
            $result .= substr($block, $copied, $i - $copied) . preg_replace('/[^\n]/', ' ', substr($block, $i, $end - $i));
            $copied = $end;
            $i = $end - 1;
        }

        return $result . substr($block, $copied);
    }

    /**
     * Début de la première suite de la liste placée à partir de $from. Les
     * appels se font à $from croissant : le curseur ne recule jamais.
     *
     * @param list<int> $starts
     *
     * @param-out int $cursor
     */
    private static function nextRun(array $starts, ?int &$cursor, int $from): ?int
    {
        $cursor ??= 0;
        while (isset($starts[$cursor]) && $starts[$cursor] < $from) {
            ++$cursor;
        }

        return $starts[$cursor] ?? null;
    }
}
