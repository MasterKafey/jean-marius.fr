<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Pages\Domain\InvalidPage;
use App\Pages\Domain\PageNotFound;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class ApprovePageRevisionHandler
{
    public function __construct(private PageWrites $writes) {}

    /**
     * Les références de la révision ont été vérifiées à son enregistrement,
     * et une étude de cas qu'elle cite ne peut pas être supprimée entre-temps.
     *
     * @throws PageNotFound
     * @throws StaleVersion Jean valide la révision qu'il a vue, pas une plus récente
     * @throws Forbidden    réservé à Jean
     * @throws InvalidPage  aucune révision, ou révision invalide
     */
    public function __invoke(ApprovePageRevision $command): PageAdminView
    {
        $page = $this->writes->load($command->key, $command->version);
        $page->approveRevision($command->version, $command->actor, $this->writes->now());
        $this->writes->commit($page);

        return PageViews::view($page);
    }
}
