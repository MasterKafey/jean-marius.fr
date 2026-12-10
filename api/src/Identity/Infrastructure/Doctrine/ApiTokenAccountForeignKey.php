<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\ToolEvents;

/**
 * ApiToken référence le compte par son identifiant (chaîne), pas par une
 * association : le mapping ne peut pas exprimer la clé étrangère. Ce
 * complément l'ajoute au schéma attendu, comme la migration le fait en base,
 * pour que doctrine:schema:validate reste cohérent.
 */
#[AsDoctrineListener(event: ToolEvents::postGenerateSchema)]
final class ApiTokenAccountForeignKey
{
    public function postGenerateSchema(GenerateSchemaEventArgs $args): void
    {
        $args->getSchema()
            ->getTable('api_tokens')
            ->addForeignKeyConstraint('accounts', ['account_id'], ['id'], [], 'fk_api_tokens_account_id');
    }
}
