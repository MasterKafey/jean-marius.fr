<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

use App\Pages\Domain\InvalidPage;
use App\Shared\Domain\Validation\Violations;

/**
 * Liste ordonnée des blocs d'une page : 30 au plus, identifiants uniques,
 * l'accroche seulement en tête et une seule fois.
 *
 * @phpstan-import-type MarkdownField from Block
 */
final readonly class Blocks
{
    public const int MAX = 30;

    /**
     * @param list<Block> $items
     */
    private function __construct(public array $items) {}

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * @param array<mixed> $data liste de blocs sous la forme de Block::toArray()
     *
     * @throws InvalidPage un ou plusieurs types absents ou inconnus, tous signalés
     */
    public static function fromArray(array $data): self
    {
        $blocks = [];
        $unknown = [];
        foreach (array_values($data) as $index => $block) {
            try {
                $blocks[] = Block::fromArray(\is_array($block) ? $block : []);
            } catch (InvalidPage $e) {
                foreach ($e->violations as $violation) {
                    $unknown[] = ['field' => \sprintf('blocks[%d].%s', $index, $violation['field']), 'message' => $violation['message']];
                }
            }
        }
        if ([] !== $unknown) {
            throw InvalidPage::withViolations($unknown);
        }

        return new self($blocks);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        return array_map(static fn(Block $block): array => $block->toArray(), $this->items);
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    public function violations(): array
    {
        $violations = new Violations();
        $violations->count('blocks', \count($this->items), 0, self::MAX);

        $hero = false;
        $ids = [];
        foreach ($this->items as $index => $block) {
            $path = \sprintf('blocks[%d]', $index);
            if (BlockType::Hero === $block->type()) {
                if ($hero) {
                    $violations->add($path . '.type', 'Une seule accroche par page.');
                } elseif (0 !== $index) {
                    $violations->add($path . '.type', "L'accroche doit être le premier bloc.");
                }
                $hero = true;
            }
            if ('' !== $block->id && \in_array($block->id, $ids, true)) {
                $violations->add($path . '.id', 'Cet identifiant de bloc est déjà utilisé.');
            }
            $ids[] = $block->id;
            $violations->merge($block->violations($path));
        }

        return $violations->all();
    }

    /**
     * @return list<MarkdownField>
     */
    public function markdownFields(): array
    {
        $fields = [];
        foreach ($this->items as $index => $block) {
            $fields = [...$fields, ...$block->markdownFields(\sprintf('blocks[%d]', $index))];
        }

        return $fields;
    }

    /**
     * Identifiants des blocs ajoutés, retirés, modifiés ou déplacés entre
     * cette liste et $other. Un bloc est déplacé quand il sort de la plus
     * longue suite de blocs communs restés dans le même ordre : monter un
     * bloc ne compte pas ceux qu'il a dépassés.
     *
     * @return list<string>
     */
    public function changedIds(self $other): array
    {
        $changed = [];
        foreach ($this->items as $block) {
            $theirs = $other->find($block->id);
            if (!$theirs instanceof Block || $theirs->toArray() !== $block->toArray()) {
                $changed[] = $block->id;
            }
        }
        foreach ($other->items as $block) {
            if (!$this->find($block->id) instanceof Block) {
                $changed[] = $block->id;
            }
        }

        $mine = $this->commonIds($other);
        $kept = $this->longestCommonOrder($mine, $other->commonIds($this));

        return array_values(array_unique([...$changed, ...array_diff($mine, $kept)]));
    }

    private function find(string $id): ?Block
    {
        foreach ($this->items as $block) {
            if ($id === $block->id) {
                return $block;
            }
        }

        return null;
    }

    /**
     * Identifiants de cette liste aussi présents dans $other, dans l'ordre de cette liste.
     *
     * @return list<string>
     */
    private function commonIds(self $other): array
    {
        $ids = [];
        foreach ($this->items as $block) {
            if ($other->find($block->id) instanceof Block) {
                $ids[] = $block->id;
            }
        }

        return $ids;
    }

    /**
     * Plus longue sous-suite commune de deux listes d'identifiants (programmation dynamique).
     *
     * @param list<string> $a
     * @param list<string> $b
     *
     * @return list<string>
     */
    private function longestCommonOrder(array $a, array $b): array
    {
        $rows = \count($a);
        $columns = \count($b);
        $length = array_fill(0, $rows + 1, array_fill(0, $columns + 1, 0));
        for ($i = $rows - 1; $i >= 0; --$i) {
            for ($j = $columns - 1; $j >= 0; --$j) {
                $length[$i][$j] = $a[$i] === $b[$j]
                    ? $length[$i + 1][$j + 1] + 1
                    : max($length[$i + 1][$j], $length[$i][$j + 1]);
            }
        }

        $kept = [];
        $i = 0;
        $j = 0;
        while ($i < $rows && $j < $columns) {
            if ($a[$i] === $b[$j]) {
                $kept[] = $a[$i];
                ++$i;
                ++$j;
            } elseif ($length[$i + 1][$j] >= $length[$i][$j + 1]) {
                ++$i;
            } else {
                ++$j;
            }
        }

        return $kept;
    }
}
