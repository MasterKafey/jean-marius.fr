<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Type;

/**
 * Document jsonb que la persistance ne sait pas relire. C'est une panne
 * (donnée corrompue ou écrite hors de l'application), jamais une donnée
 * remplacée en silence. Levée par le type sans contexte de ligne, elle est
 * relevée par le dépôt avec la table et l'identifiant (inRow, locate).
 */
final class UnreadableJsonDocument extends \RuntimeException
{
    private function __construct(string $message, private readonly string $reason, \Throwable $previous)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function because(string $what, \Throwable $previous): self
    {
        $reason = \sprintf('%s : %s', $what, $previous->getMessage());

        return new self(\sprintf('Document JSON illisible (%s).', $reason), $reason, $previous);
    }

    public function inRow(string $table, string $id): self
    {
        return new self(\sprintf('Document JSON illisible dans la table %s, ligne %s (%s).', $table, $id, $this->reason), $this->reason, $this);
    }

    /**
     * Retrouve la ligne fautive quand le chargement de plusieurs lignes a
     * échoué : relit chaque document de la table avec son type. Chemin
     * d'erreur seulement, sur de petites tables.
     *
     * @param array<string, string> $columns nom de colonne => nom du type Doctrine
     */
    public static function locate(Connection $connection, string $table, string $idColumn, array $columns, self $error): self
    {
        $platform = $connection->getDatabasePlatform();
        $select = \sprintf('SELECT %s, %s FROM %s', $idColumn, implode(', ', array_keys($columns)), $table);
        foreach ($connection->iterateAssociative($select) as $row) {
            foreach ($columns as $column => $type) {
                try {
                    Type::getType($type)->convertToPHPValue($row[$column], $platform);
                } catch (\RuntimeException $e) {
                    // Les types jsonb du projet ne lèvent que cette exception à la lecture.
                    if (!$e instanceof self) {
                        throw $e;
                    }
                    $id = $row[$idColumn];

                    return $e->inRow($table, \is_scalar($id) ? (string) $id : '?');
                }
            }
        }

        return $error;
    }
}
