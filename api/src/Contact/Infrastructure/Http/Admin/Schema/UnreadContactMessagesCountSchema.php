<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Nombre de messages non lus.', required: ['count'])]
final class UnreadContactMessagesCountSchema
{
    #[OA\Property(example: 2, minimum: 0)]
    public int $count;
}
