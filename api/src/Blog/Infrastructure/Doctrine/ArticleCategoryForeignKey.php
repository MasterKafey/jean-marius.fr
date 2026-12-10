<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\ToolEvents;

/**
 * Le contenu d'un article référence sa catégorie par son identifiant (champ de
 * l'embeddable ArticleContent), pas par une association : le mapping ne peut
 * pas exprimer la clé étrangère. Ce complément l'ajoute au schéma attendu,
 * comme la migration le fait en base, pour que doctrine:schema:validate reste
 * cohérent. RESTRICT : une catégorie utilisée ne peut pas être supprimée.
 */
#[AsDoctrineListener(event: ToolEvents::postGenerateSchema)]
final class ArticleCategoryForeignKey
{
    public function postGenerateSchema(GenerateSchemaEventArgs $args): void
    {
        $args->getSchema()
            ->getTable('articles')
            ->addForeignKeyConstraint('categories', ['category_id'], ['id'], ['onDelete' => 'RESTRICT'], 'fk_articles_category_id');
    }
}
