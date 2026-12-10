<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Doctrine;

use App\Blog\Domain\Article;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Events;

/**
 * Tout article hydraté par Doctrine (find, DQL) reçoit sa révision en attente
 * et ses anciens slugs, lus sur la connexion de son EntityManager.
 */
#[AsDoctrineListener(event: Events::postLoad)]
final class LoadArticleSideTables
{
    public function postLoad(PostLoadEventArgs $args): void
    {
        $entity = $args->getObject();
        if ($entity instanceof Article) {
            new ArticleSideTables($args->getObjectManager()->getConnection())->load($entity);
        }
    }
}
