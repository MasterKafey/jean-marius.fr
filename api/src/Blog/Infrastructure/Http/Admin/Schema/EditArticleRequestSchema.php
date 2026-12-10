<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\Admin\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Modification d\'un article.', required: ['version', 'changes'])]
final class EditArticleRequestSchema
{
    #[OA\Property(description: 'Version lue par le client (409 si elle n\'est plus courante).', example: 3)]
    public int $version;

    #[OA\Property(ref: new Model(type: ArticleContentChangesSchema::class))]
    public ArticleContentChangesSchema $changes;

    #[OA\Property(description: 'Article publié : Jean propose sa modification comme révision. Celle de l\'agent l\'est toujours.', type: 'boolean', default: false)]
    public bool $asRevision = false;
}
