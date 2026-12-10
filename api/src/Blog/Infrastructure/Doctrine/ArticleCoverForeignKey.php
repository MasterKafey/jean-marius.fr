<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\ToolEvents;

/**
 * Même technique que ArticleCategoryForeignKey : la couverture d'un article est
 * l'identifiant d'un média (champ de l'embeddable ArticleContent), pas une
 * association. Ce complément ajoute la clé étrangère au schéma attendu, comme la
 * migration le fait en base. RESTRICT : un média utilisé ne peut pas disparaître.
 * La table article_revisions, hors mapping, a sa propre clé dans la migration.
 */
#[AsDoctrineListener(event: ToolEvents::postGenerateSchema)]
final class ArticleCoverForeignKey
{
    public function postGenerateSchema(GenerateSchemaEventArgs $args): void
    {
        $args->getSchema()
            ->getTable('articles')
            ->addForeignKeyConstraint('media', ['cover_media_id'], ['id'], ['onDelete' => 'RESTRICT'], 'fk_articles_cover_media_id');
    }
}
