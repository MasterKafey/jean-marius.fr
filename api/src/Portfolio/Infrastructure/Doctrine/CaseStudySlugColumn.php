<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\ToolEvents;

/**
 * La colonne slug d'une étude de cas recopie content.slug pour l'index
 * unique et les recherches par adresse. L'agrégat n'a pas de propriété slug
 * (le slug vit dans son contenu) : le mapping ne peut pas la déclarer. Un
 * déclencheur de la migration la remplit à chaque écriture, si bien qu'elle
 * ne peut pas diverger du contenu, même écrite hors de l'application. Ce
 * complément l'ajoute au schéma attendu, comme ArticleCategoryForeignKey,
 * pour que doctrine:schema:validate reste cohérent.
 */
#[AsDoctrineListener(event: ToolEvents::postGenerateSchema)]
final class CaseStudySlugColumn
{
    public function postGenerateSchema(GenerateSchemaEventArgs $args): void
    {
        $table = $args->getSchema()->getTable('case_studies');
        $table->addColumn('slug', Types::STRING, ['length' => 100]);
        $table->addUniqueIndex(['slug'], 'uniq_case_studies_slug');
    }
}
