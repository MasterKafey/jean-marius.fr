<?php

declare(strict_types=1);

namespace App\Blog\Domain;

enum ArticleStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Published = 'published';
    case Unpublished = 'unpublished';

    /**
     * @param bool $scheduled vrai pour un article publié dont la date est dans le futur
     */
    public function label(bool $scheduled = false): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::InReview => 'En relecture',
            self::Published => $scheduled ? 'Programmé' : 'Publié',
            self::Unpublished => 'Dépublié',
        };
    }
}
