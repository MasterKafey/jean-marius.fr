<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Pages\Domain\PageNotFound;
use App\Pages\Domain\PageRepository;

final readonly class GetPage
{
    public function __construct(private PageRepository $pages) {}

    /**
     * @throws PageNotFound
     */
    public function __invoke(string $key): PageAdminView
    {
        return PageViews::view($this->pages->get(PageWrites::key($key)));
    }
}
