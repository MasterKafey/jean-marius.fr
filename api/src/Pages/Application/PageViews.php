<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Pages\Domain\Page;
use App\Shared\Application\ParisDate;
use App\Shared\Domain\Revision\PendingRevision;

/**
 * Construit les vues d'administration d'une page.
 */
final class PageViews
{
    private function __construct() {}

    public static function view(Page $page): PageAdminView
    {
        $revision = $page->pendingRevision();

        return new PageAdminView(
            key: $page->key()->value,
            label: $page->key()->label(),
            version: $page->version(),
            content: PageContentView::from($page->content()),
            pendingRevision: $revision instanceof PendingRevision ? new PagePendingRevisionView(
                PageContentView::from($revision->content),
                $revision->authorRole->value,
                ParisDate::format($revision->createdAt),
                $page->content()->changedFields($revision->content),
            ) : null,
            updatedAt: ParisDate::format($page->updatedAt()),
        );
    }

    public static function summary(Page $page): PageAdminSummary
    {
        return new PageAdminSummary(
            key: $page->key()->value,
            label: $page->key()->label(),
            updatedAt: ParisDate::format($page->updatedAt()),
            hasPendingRevision: $page->pendingRevision() instanceof PendingRevision,
        );
    }
}
