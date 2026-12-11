<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Pages\Domain\InvalidPage;
use App\Pages\Domain\PageNotFound;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class RejectPageRevisionHandler
{
    public function __construct(private PageWrites $writes) {}

    /**
     * @throws PageNotFound
     * @throws StaleVersion Jean rejette la révision qu'il a vue
     * @throws Forbidden    réservé à Jean
     * @throws InvalidPage  aucune révision en attente
     */
    public function __invoke(RejectPageRevision $command): PageAdminView
    {
        $page = $this->writes->load($command->key, $command->version);
        $page->rejectRevision($command->version, $command->actor, $this->writes->now());
        $this->writes->commit($page);

        return PageViews::view($page);
    }
}
