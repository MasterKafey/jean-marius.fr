<?php

declare(strict_types=1);

namespace App\Blog\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\InvalidSlug;
use App\Shared\Domain\RecordsEvents;
use App\Shared\Domain\Slug;

final class Category
{
    use RecordsEvents;

    public const int NAME_MAX = 60;

    private function __construct(
        private readonly string $id,
        private string $name,
        private readonly Slug $slug,
    ) {}

    /**
     * Le slug dérive du nom à la création, puis ne bouge plus.
     *
     * @throws InvalidArticle
     */
    public static function create(string $id, string $name, Actor $actor, \DateTimeImmutable $at): self
    {
        $name = self::validName($name);
        try {
            $slug = Slug::fromTitle($name);
        } catch (InvalidSlug) {
            throw InvalidArticle::because('name', 'Le nom doit contenir au moins une lettre ou un chiffre.');
        }
        $category = new self($id, $name, $slug);
        $category->record(CategoryEvent::created($category, $actor, $at));

        return $category;
    }

    /**
     * Renommer ne change pas le slug : les URLs restent stables. Réservé à
     * Jean : le libellé change sur les articles publiés sans validation.
     *
     * @throws Forbidden
     * @throws InvalidArticle
     */
    public function rename(string $name, Actor $actor, \DateTimeImmutable $at): void
    {
        $this->assertOwner($actor);
        $this->name = self::validName($name);
        $this->record(CategoryEvent::renamed($this, $actor, $at));
    }

    /**
     * Le contrôle « la catégorie contient encore des articles » relève de la couche application.
     *
     * @throws Forbidden
     */
    public function markDeleted(Actor $actor, \DateTimeImmutable $at): void
    {
        $this->assertOwner($actor);

        $this->record(CategoryEvent::deleted($this, $actor, $at));
    }

    /**
     * @throws Forbidden
     */
    private function assertOwner(Actor $actor): void
    {
        if (ActorRole::Owner !== $actor->role) {
            throw Forbidden::ownerOnly();
        }
    }

    public function id(): string
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function slug(): Slug
    {
        return $this->slug;
    }

    private static function validName(string $name): string
    {
        $name = trim($name);
        if ('' === $name) {
            throw InvalidArticle::because('name', 'Le nom est obligatoire.');
        }
        if (mb_strlen($name) > self::NAME_MAX) {
            throw InvalidArticle::because('name', \sprintf('%d caractères maximum.', self::NAME_MAX));
        }

        return $name;
    }
}
